<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application;

use Johncms\Auth\CurrentUser;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Reactions\Application\DTO\ReactionBarDTO;
use Johncms\Reactions\Application\DTO\ReactionChipDTO;
use Johncms\Reactions\Application\DTO\ReactorDTO;
use Johncms\Reactions\Application\DTO\ReactorPageDTO;
use Johncms\Reactions\Application\Exceptions\ReactionAccessDeniedException;
use Johncms\Reactions\Application\Exceptions\ReactionRateLimitException;
use Johncms\Reactions\Application\Exceptions\ReactionRejectedException;
use Johncms\Reactions\Domain\ReactionRepositoryInterface;
use Johncms\Reactions\ReactionCatalog;
use Johncms\Reactions\ReactionSettings;
use Johncms\Reactions\ReactionSubjectDTO;
use Johncms\Users\ProfileLinksInterface;

/**
 * The reactions of the core: what an object shows under it, and putting or taking one back.
 *
 * A member holds one reaction on an object: putting another replaces it, putting the same one
 * again takes it back. Only the smilies of the catalog are shown and counted; the votes for a
 * smiley that left it stay, and come back with it.
 */
final readonly class ReactionsService implements ReactionBarsInterface
{
    /** The addresses of the reactions of an object: `/reactions/<kind>/<id>`. */
    public const string URL = '/reactions/';

    /** Members on one page of those who put a reaction. */
    public const int REACTORS_PER_PAGE = 30;

    /** An object holding this many reactions or fewer shows the faces of the members instead of numbers. */
    public const int FACES = 3;

    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    /** A click the database broke off as a deadlock with another one is tried again. */
    private const int ATTEMPTS = 3;

    public function __construct(
        private ReactionRepositoryInterface $reactions,
        private ReactionCatalog $catalog,
        private ReactionSettings $settings,
        private ReactionAccess $access,
        private ReactionRateLimiter $rateLimiter,
        private TransactionManagerInterface $transactions,
        private CurrentUser $currentUser,
        private ProfileLinksInterface $profileLinks,
        private ReactionNotifier $notifier,
    ) {
    }

    /**
     * The reactions under each of the objects of a page, read at once. Empty when the reactions
     * of the site are off.
     *
     * @param array<int, bool> $open Whether each object takes new reactions, by its id.
     * @param list<int>        $bans Kinds of ban that keep their holder from reacting to objects of the kind.
     * @return array<int, ReactionBarDTO> By the id of the object.
     */
    public function bars(string $subjectType, array $open, array $bans = [1]): array
    {
        if (! $this->settings->enabled() || $open === []) {
            return [];
        }

        $ids = array_keys($open);
        $codes = array_keys($this->catalog->all());
        $counts = $this->reactions->countBySubjects($subjectType, $ids, $codes);
        $own = $this->currentUser->isValid() ? $this->reactions->getOwnBySubjects($subjectType, $ids, $this->currentUser->id()) : [];
        $mayReact = $this->access->mayReact($bans);
        $few = array_keys(array_filter($counts, static fn (array $byCode): bool => array_sum($byCode) <= self::FACES));
        $faces = $this->reactions->getReactorIdsBySubjects($subjectType, $few, $codes);

        $bars = [];
        foreach ($open as $id => $isOpen) {
            $bars[$id] = $this->bar(
                subjectType: $subjectType,
                subjectId: $id,
                counts: $counts[$id] ?? [],
                faces: $faces[$id] ?? [],
                mine: $own[$id] ?? null,
                canReact: $mayReact && $isOpen,
            );
        }

        return $bars;
    }

    /**
     * Puts the reaction on the object, replaces the one the member had there, or takes it back
     * when it is the same one.
     *
     * @throws ReactionAccessDeniedException
     * @throws ReactionRejectedException
     * @throws ReactionRateLimitException
     */
    public function toggle(ReactionSubjectDTO $subject, string $code): ReactionBarDTO
    {
        $this->access->ensureCanReact($subject);
        $reaction = $this->catalog->find($code) ?? throw new ReactionRejectedException(d__('system', 'This reaction cannot be put.'));

        $userId = $this->currentUser->id();
        if (! $this->rateLimiter->take($userId)) {
            throw new ReactionRateLimitException(d__('system', 'Too many reactions in a short time. Try again in a minute.'));
        }

        $this->transactions->run(function () use ($subject, $code, $reaction, $userId): void {
            // The reactions of the object are locked first and the member's own after them: the
            // same order for everybody, so two members wait for each other instead of each holding
            // what the other needs.
            $held = $this->reactions->countKindsForUpdate($subject->type, $subject->id);
            $own = $this->reactions->findOwnForUpdate($subject->type, $subject->id, $userId);
            if ($own === $code) {
                $this->reactions->remove($subject->type, $subject->id, $userId);
                $this->notifier->removed($subject, $userId);

                return;
            }

            $this->ensureRoomFor($held, $code, $own);

            $now = gmdate(self::DATE_FORMAT);
            if ($own === null) {
                $this->reactions->add($subject->type, $subject->id, $userId, $code, $now, $subject->ownerId);
                $this->notifier->added($subject, $userId, (string) $this->currentUser->user()->name, $reaction);
            } else {
                $this->reactions->change($subject->type, $subject->id, $userId, $code, $now);
                $this->notifier->replaced($subject, $userId, $reaction);
            }
        }, self::ATTEMPTS);

        return $this->bars($subject->type, [$subject->id => true], $subject->bans)[$subject->id];
    }

    /**
     * Who put the reaction on the object, a page of them.
     *
     * @throws ReactionRejectedException
     */
    public function reactors(ReactionSubjectDTO $subject, string $code, int $page): ReactorPageDTO
    {
        $reaction = $this->catalog->find($code) ?? throw new ReactionRejectedException(d__('system', 'This reaction cannot be put.'));
        $page = max(1, $page);
        $total = $this->reactions->countReactors($subject->type, $subject->id, $code);
        $rows = $this->reactions->getReactors(
            $subject->type,
            $subject->id,
            $code,
            self::REACTORS_PER_PAGE,
            ($page - 1) * self::REACTORS_PER_PAGE,
        );

        $this->profileLinks->preload(array_column($rows, 'user_id'));
        $reactors = [];
        foreach ($rows as $row) {
            $reactors[] = new ReactorDTO(
                id: $row['user_id'],
                name: $row['name'],
                profileUrl: $row['name'] === '' ? null : $this->profileLinks->urlOf($row['user_id']),
            );
        }

        return new ReactorPageDTO(
            reaction: $reaction,
            reactors: $reactors,
            total: $total,
            nextPage: $page * self::REACTORS_PER_PAGE < $total ? $page + 1 : null,
        );
    }

    /**
     * The reactions of objects that are deleted, and the notifications about them. Called by the
     * module inside the transaction that deletes them.
     *
     * @param list<int> $subjectIds
     */
    public function deleteForSubjects(string $subjectType, array $subjectIds): void
    {
        $this->reactions->deleteForSubjects($subjectType, $subjectIds);
        $this->notifier->subjectsDeleted($subjectType, $subjectIds);
    }

    /**
     * Reactions of the set others put on what the member wrote; null when the reactions of the
     * site are off.
     */
    public function receivedBy(int $userId): ?int
    {
        if (! $this->settings->enabled()) {
            return null;
        }

        return $this->reactions->countReceived($userId, array_keys($this->catalog->all()));
    }

    /** The reactions of an account that is deleted: the objects count them no more. */
    public function deleteForUser(int $userId): void
    {
        $this->reactions->deleteForUser($userId);
    }

    /**
     * A new kind is refused once the object holds as many as it may. The kind the member replaces
     * leaves the count when nobody else holds it.
     *
     * @param array<string, int> $held How many members put each code on the object.
     * @throws ReactionRejectedException
     */
    private function ensureRoomFor(array $held, string $code, ?string $replaced): void
    {
        if ($replaced !== null && isset($held[$replaced])) {
            $held[$replaced]--;
        }

        $kinds = array_intersect_key(array_filter($held), $this->catalog->all());
        if (! isset($kinds[$code]) && count($kinds) >= $this->settings->maxKinds()) {
            throw new ReactionRejectedException(d__('system', 'There are too many different reactions here already: join one of them.'));
        }
    }

    /**
     * @param array<string, int>       $counts
     * @param array<string, list<int>> $faces
     */
    private function bar(string $subjectType, int $subjectId, array $counts, array $faces, ?string $mine, bool $canReact): ReactionBarDTO
    {
        $catalog = $this->catalog->all();
        $order = array_flip(array_keys($catalog));
        uksort($counts, static fn (string $a, string $b): int => [$counts[$b], $order[$a]] <=> [$counts[$a], $order[$b]]);

        $chips = [];
        foreach ($counts as $code => $count) {
            $chips[] = new ReactionChipDTO(reaction: $catalog[$code], count: $count, mine: $code === $mine, faces: $faces[$code] ?? []);
        }

        return new ReactionBarDTO(
            subjectType: $subjectType,
            subjectId: $subjectId,
            chips: $chips,
            visible: $this->settings->visibleChips(),
            canReact: $canReact,
            full: count($chips) >= $this->settings->maxKinds(),
            url: self::URL . $subjectType . '/' . $subjectId,
        );
    }
}
