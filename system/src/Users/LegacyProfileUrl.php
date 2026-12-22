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

/**
 * The addresses a profile had before 10.0: /profile/?user=5 and /users/profile.php?user=5, the page
 * of the profile named by "act".
 */
final class LegacyProfileUrl
{
    /** The paths of the old addresses, without the trailing slash. */
    public const array PATHS = ['/profile', '/profile/index.php', '/users/profile.php'];

    /**
     * The current address of the page, or null when the query names no account. A page the profile
     * no longer has leads to the profile itself.
     *
     * @param array<array-key, mixed> $query
     */
    public static function resolve(array $query): ?string
    {
        $user = $query['user'] ?? null;
        if (! is_string($user) || preg_match('/^[1-9]\d{0,9}$/D', $user) !== 1) {
            return null;
        }

        return '/profile/' . $user . match ($query['act'] ?? '') {
            'karma'     => '/karma',
            'ban'       => '/bans',
            'guestbook' => '/guestbook',
            'activity'  => match ($query['mod'] ?? '') {
                'topic'    => '/activity/topics',
                'comments' => '/activity/comments',
                default    => '/activity',
            },
            default     => '/',
        };
    }
}
