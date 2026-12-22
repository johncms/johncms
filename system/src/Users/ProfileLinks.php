<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Users;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\ModuleRegistry;

/**
 * Members open every profile, guests only the cards left open to them (PublicProfiles), and the
 * profile is a module that may be switched off.
 */
final readonly class ProfileLinks implements ProfileLinksInterface
{
    private const string MODULE = 'johncms/profile';

    public function __construct(
        private CurrentUser $currentUser,
        private ModuleRegistry $modules,
        private PublicProfiles $publicProfiles,
    ) {
    }

    public function canView(int $userId): bool
    {
        return $userId > 0 && ($this->currentUser->isValid() || $this->publicProfiles->isOpen($userId));
    }

    public function urlOf(int $userId): ?string
    {
        if (! $this->currentUser->isValid()) {
            return $this->publicUrlOf($userId);
        }

        return $userId > 0 && $this->moduleEnabled() ? '/profile/' . $userId : null;
    }

    public function publicUrlOf(int $userId): ?string
    {
        return $this->moduleEnabled() && $this->publicProfiles->isOpen($userId) ? '/profile/' . $userId . '/' : null;
    }

    public function preload(array $userIds): void
    {
        $this->publicProfiles->preload($userIds);
    }

    private function moduleEnabled(): bool
    {
        return isset($this->modules->enabled()[self::MODULE]);
    }
}
