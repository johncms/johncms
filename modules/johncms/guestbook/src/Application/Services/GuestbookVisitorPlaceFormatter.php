<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Services;

use Johncms\Users\VisitorPlaceProviderInterface;
use Johncms\Utils\PlainTextFormatter;
use Twig\Markup;

final class GuestbookVisitorPlaceFormatter implements VisitorPlaceProviderInterface
{
    public function describe(string $place): ?Markup
    {
        $path = rtrim(explode('?', $place, 2)[0], '/');
        if (preg_match('~^' . GuestbookPaths::ADMIN_CLUB . '(?:edit|delpost)/\d+$~D', $path) !== 1) {
            return null;
        }

        $url = (string) config('johncms.homeurl', '') . GuestbookPaths::PUBLIC_FEED;

        return new Markup('<a href="' . PlainTextFormatter::escape($url) . '">' . d__('system', 'Guestbook') . '</a>', 'UTF-8');
    }
}
