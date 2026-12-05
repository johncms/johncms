<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Services;

final class GuestbookPaths
{
    public const string PUBLIC_FEED = '/guestbook/';
    public const string ADMIN_CLUB = '/admin-club/';

    public static function feed(bool $adminClub): string
    {
        return $adminClub ? self::ADMIN_CLUB : self::PUBLIC_FEED;
    }
}
