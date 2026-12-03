<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Request;

/** Where blocking or unblocking a user leads back to: only the pages that offer it. */
final class BlocklistReturn
{
    public static function url(Request $request, int $userId): string
    {
        return match ($request->request->get('back')) {
            'chat'    => '/mail/' . $userId,
            'profile' => '/profile/' . $userId . '/',
            default   => '/mail/blocklist',
        };
    }
}
