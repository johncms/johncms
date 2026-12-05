<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application;

use Johncms\Auth\CurrentUser;
use Johncms\Reactions\Application\Exceptions\ReactionAccessDeniedException;
use Johncms\Reactions\Application\Exceptions\ReactionSubjectNotFoundException;
use Johncms\Reactions\ReactionSettings;
use Johncms\Reactions\ReactionSubjectDTO;
use Johncms\Reactions\ReactionSubjects;

/**
 * Who may react: a signed-in member, the reactions of the site on, the object taking them, no ban
 * of the kinds the subject names. Their own objects included, as in a messenger.
 */
final readonly class ReactionAccess
{
    public function __construct(
        private ReactionSubjects $subjects,
        private ReactionSettings $settings,
        private CurrentUser $currentUser,
    ) {
    }

    /**
     * @throws ReactionSubjectNotFoundException
     */
    public function subject(string $type, int $id): ReactionSubjectDTO
    {
        if (! $this->settings->enabled()) {
            throw new ReactionSubjectNotFoundException();
        }

        return $this->subjects->get($type)?->find($id) ?? throw new ReactionSubjectNotFoundException();
    }

    /** Why the visitor may not react to the object; null when they may. */
    public function refusal(ReactionSubjectDTO $subject): ?string
    {
        if (! $this->currentUser->isValid()) {
            return d__('system', 'Sign in to react.');
        }
        if (! $subject->open) {
            return d__('system', 'No reactions are taken here.');
        }
        if ($this->isBanned($subject->bans)) {
            return d__('system', 'You are banned and cannot react here.');
        }

        return null;
    }

    /**
     * @throws ReactionAccessDeniedException
     */
    public function ensureCanReact(ReactionSubjectDTO $subject): void
    {
        $refusal = $this->refusal($subject);
        if ($refusal !== null) {
            throw new ReactionAccessDeniedException($refusal);
        }
    }

    /**
     * Whether the visitor reacts to objects of the kind at all, before each of them says whether it
     * takes reactions: for a list of them drawn at once.
     *
     * @param list<int> $bans
     */
    public function mayReact(array $bans): bool
    {
        return $this->settings->enabled() && $this->currentUser->isValid() && ! $this->isBanned($bans);
    }

    /** @param list<int> $bans */
    private function isBanned(array $bans): bool
    {
        return array_intersect_key($this->currentUser->user()->ban, array_flip($bans)) !== [];
    }
}
