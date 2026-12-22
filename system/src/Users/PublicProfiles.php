<?php

declare(strict_types=1);

namespace Johncms\Users;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Whose profiles are open to guests, as a short card.
 *
 * The site switches the cards on (`johncms.public_profiles`), and a member may keep their own
 * closed. An account waiting for a confirmation has none.
 *
 * Answers are kept for the length of the request; preload() gets the authors of a page in one query.
 */
final class PublicProfiles implements ResetInterface
{
    /** @var array<int, bool> */
    private array $open = [];

    public function enabled(): bool
    {
        return (bool) config('johncms.public_profiles', false);
    }

    public function isOpen(int $userId): bool
    {
        if ($userId <= 0 || ! $this->enabled()) {
            return false;
        }

        $this->preload([$userId]);

        return $this->open[$userId];
    }

    /** @param array<int> $userIds */
    public function preload(array $userIds): void
    {
        if (! $this->enabled()) {
            return;
        }

        $missing = array_values(array_filter(
            array_unique($userIds),
            fn (int $userId): bool => $userId > 0 && ! isset($this->open[$userId])
        ));
        if ($missing === []) {
            return;
        }

        $this->open = array_fill_keys($missing, false) + $this->open;
        $users = (new User())->scopeApproved(User::query()->whereKey($missing));
        foreach ($users->get(['id', 'set_user']) as $user) {
            $this->open[$user->id] = (bool) $user->set_user->publicProfile;
        }
    }

    public function reset(): void
    {
        $this->open = [];
    }
}
