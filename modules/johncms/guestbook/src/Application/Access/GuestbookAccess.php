<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Access;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Auth\Identity;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;

final readonly class GuestbookAccess
{
    public function __construct(
        private CurrentUser $currentUser,
        private AccessCheckerInterface $accessChecker,
    ) {
    }

    /**
     * Whether the visitor reads the feed: the admin club is read with a permission of its own,
     * not with the one of the guestbook. Its page, its entries and their reactions ask this.
     */
    public function canRead(bool $adminClub = false): bool
    {
        return $this->accessChecker->allows(self::readPermission($adminClub));
    }

    /** Whether the member reads the feed, by the rule of canRead(): whom its mentions may reach. */
    public function openTo(Identity $identity, bool $adminClub): bool
    {
        return $this->accessChecker->allowsFor($identity, self::readPermission($adminClub));
    }

    /** The permission to write, before the bans: the reactions check those themselves. */
    public function canPost(): bool
    {
        return $this->accessChecker->allows(GuestbookPermissions::POST);
    }

    public function canWrite(): bool
    {
        return $this->canPost()
            && ! isset($this->currentUser->user()->ban['1'])
            && ! isset($this->currentUser->user()->ban['13']);
    }

    public function canClear(): bool
    {
        return $this->accessChecker->allows(GuestbookPermissions::CLEAR);
    }

    private static function readPermission(bool $adminClub): string
    {
        return $adminClub ? GuestbookPermissions::ADMIN_CLUB_VIEW : GuestbookPermissions::VIEW;
    }
}
