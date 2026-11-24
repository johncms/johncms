<?php

declare(strict_types=1);

namespace Johncms\Auth\Authorization;

use Johncms\Auth\CurrentUser;

final readonly class UserOriginVisibility
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private CurrentUser $currentUser,
        private RoleLevels $roleLevels,
    ) {
    }

    public function allows(int $userId): bool
    {
        return isset($this->visibleAccounts([$userId])[$userId]);
    }

    public function allowsAtLevels(int $targetLevel, int $visitorLevel): bool
    {
        return $targetLevel <= $visitorLevel && $this->accessChecker->allows(CorePermissions::USERS_ORIGIN_VIEW);
    }

    /**
     * @param list<int> $userIds
     * @return array<int, int> Visible account IDs mapped to their levels.
     */
    public function visibleAccounts(array $userIds): array
    {
        if ($userIds === [] || ! $this->accessChecker->allows(CorePermissions::USERS_ORIGIN_VIEW)) {
            return [];
        }

        $visitorLevel = $this->roleLevels->highest($this->currentUser->identity());

        return array_filter(
            $this->roleLevels->highestGrantedToMany($userIds),
            static fn (int $targetLevel): bool => $targetLevel <= $visitorLevel,
        );
    }
}
