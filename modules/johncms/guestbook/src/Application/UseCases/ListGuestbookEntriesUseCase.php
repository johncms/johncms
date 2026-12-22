<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\RoleLevels;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\CurrentUser;
use Johncms\Comments\Application\MessageQuote;
use Johncms\Comments\Application\QuoteKind;
use Johncms\Comments\Application\ReplyExcerpt;
use Johncms\Modules\Guestbook\Application\DTO\GuestbookEntryDTO;
use Johncms\Modules\Guestbook\Application\DTO\GuestbookEntryMetaDTO;
use Johncms\Modules\Guestbook\Application\DTO\GuestbookEntryReplyDTO;
use Johncms\Modules\Guestbook\Application\DTO\GuestbookEntryUserDTO;
use Johncms\Modules\Guestbook\Application\Reactions\GuestbookEntryReactionSubject;
use Johncms\Modules\Guestbook\Application\Services\GuestbookEntryTextFormatter;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPaths;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;
use Johncms\Modules\Guestbook\Domain\Repository\GuestbookEntryRepositoryInterface;
use Johncms\Reactions\Application\ReactionBarsInterface;
use Johncms\Users\ProfileLinksInterface;
use Johncms\Users\User;

final readonly class ListGuestbookEntriesUseCase
{
    public function __construct(
        private GuestbookEntryRepositoryInterface $repository,
        private CurrentUser $currentUser,
        private GuestbookEntryTextFormatter $textFormatter,
        private AccessCheckerInterface $accessChecker,
        private RoleLevels $roleLevels,
        private StaffTitles $staffTitles,
        private ProfileLinksInterface $profileLinks,
        private ReplyExcerpt $excerpt,
        private MessageQuote $quote,
        private ReactionBarsInterface $reactions,
    ) {
    }

    public function count(bool $adminClub): int
    {
        return $this->repository->countEntries($adminClub);
    }

    /**
     * @return GuestbookEntryDTO[]
     */
    public function getPage(bool $adminClub, int $limit, int $offset): array
    {
        $entries = $this->repository->getEntries($adminClub, $limit, $offset);

        // The whole page asks about the standing of its authors at once, rather than a query per
        // row: the answer decides which entries carry the buttons of the staff.
        $authorIds = $entries
            ->map(static fn (GuestbookEntry $entry): ?int => $entry->user?->id)
            ->filter()
            ->values()
            ->all();
        $authorLevels = $this->roleLevels->highestGrantedToMany($authorIds);
        $this->profileLinks->preload($authorIds);
        $answered = $this->repository->getByIds(array_values(array_unique(array_filter(
            $entries->map(static fn (GuestbookEntry $entry): ?int => $entry->reply_to_id)->all()
        ))));
        $this->staffTitles->preload([
            ...$authorIds,
            ...array_values(array_map(static fn (GuestbookEntry $entry): int => (int) $entry->user_id, $answered)),
        ]);

        $bars = $this->reactions->bars(
            GuestbookEntryReactionSubject::TYPE,
            array_fill_keys($entries->map(static fn (GuestbookEntry $entry): int => $entry->id)->all(), $this->accessChecker->allows(GuestbookPermissions::POST)),
            GuestbookEntryReactionSubject::BANS,
        );

        return $entries->map(function (GuestbookEntry $entry) use ($authorLevels, $answered, $bars) {
            return new GuestbookEntryDTO(
                id:           $entry->id,
                name:         $entry->name,
                isOnline:     $entry->is_online,
                createdAt:    $entry->time,
                createdAtIso: gmdate(DATE_ATOM, (int) $entry->getRawOriginal('time')),
                updateAt:     (string) $entry->edit_time,
                editCount:    $entry->edit_count,
                updatedBy:    $entry->edit_who,
                text:         $this->textFormatter->formatPost($entry),
                userId:       $entry->user_id,
                user:         $this->getUser($entry),
                meta:         $this->getMeta($entry, $authorLevels),
                replyTo:      $this->getReplyTo($answered[$entry->reply_to_id ?? 0] ?? null, $entry->text),
                reactions:    $bars[$entry->id] ?? null,
            );
        })->all();
    }

    /**
     * The entry a text being written answers, as the form recalls it: null when there is no such
     * entry in the guestbook being read.
     */
    public function findAnswered(bool $adminClub, int $id): ?GuestbookEntryReplyDTO
    {
        $entry = $id > 0 ? $this->repository->find($id) : null;
        if ($entry === null || $entry->adm !== $adminClub) {
            return null;
        }

        return $this->getReplyTo($entry);
    }

    /**
     * The entry answered, or null when the entry answers none, the one it answered is gone, or its
     * text quotes that one: the quote names the author and leads to the entry.
     */
    private function getReplyTo(?GuestbookEntry $answered, string $text = ''): ?GuestbookEntryReplyDTO
    {
        if ($answered === null) {
            return null;
        }

        $url = '/guestbook/entry/' . $answered->id;
        $quoted = $this->quote->kindIn($text, $url);
        if ($quoted === QuoteKind::Linked) {
            return null;
        }

        return new GuestbookEntryReplyDTO(
            id:         $answered->id,
            // The model hands the name out escaped; the template escapes the stored one.
            authorName: $answered->user->name ?? (string) $answered->getRawOriginal('name'),
            excerpt:    $quoted === QuoteKind::None ? $this->excerpt->of($answered->text, $this->staffTitles->isStaff((int) $answered->user_id)) : null,
            url:        $url,
        );
    }

    private function getUser(GuestbookEntry $entry): ?GuestbookEntryUserDTO
    {
        $user = $entry->user;
        if (! $user) {
            return null;
        }

        return new GuestbookEntryUserDTO(
            id:         $user->id,
            profileUrl: $this->profileLinks->urlOf($user->id) ?? '',
            rightsName: $this->staffTitles->titleFor((int) $user->id),
            status:     $user->status,
        );
    }

    /**
     * @param array<int, int> $authorLevels
     */
    private function getMeta(GuestbookEntry $entry, array $authorLevels): ?GuestbookEntryMetaDTO
    {
        $canSeeOrigin = $this->accessChecker->allows(CorePermissions::USERS_ORIGIN_VIEW);
        $canManage = $this->accessChecker->allows(GuestbookPermissions::ENTRY_MANAGE)
            && $this->standsAtOrBelow($entry, $authorLevels);

        if (! $canSeeOrigin && ! $canManage) {
            return null;
        }

        $baseUrl = GuestbookPaths::feed($entry->adm);

        return new GuestbookEntryMetaDTO(
            ip:          $canSeeOrigin ? $entry->ip : null,
            userAgent:   $canSeeOrigin ? $entry->browser : null,
            canManage:   $canManage,
            editUrl:     $canManage ? $baseUrl . 'edit/' . $entry->id : null,
            deleteUrl:   $canManage ? $baseUrl . 'delpost/' . $entry->id : null,
        );
    }

    /**
     * Whether the author of the entry stands no higher than the visitor. An entry left by a
     * guest belongs to nobody and is managed by any of the staff.
     *
     * @param array<int, int> $authorLevels
     */
    private function standsAtOrBelow(GuestbookEntry $entry, array $authorLevels): bool
    {
        $author = $entry->user;

        if ($author === null) {
            return true;
        }

        return ($authorLevels[$author->id] ?? 0) <= $this->roleLevels->highest($this->currentUser->identity());
    }
}
