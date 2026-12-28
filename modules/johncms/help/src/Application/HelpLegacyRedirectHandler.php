<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Help\Application;

use Johncms\Http\Request;

final readonly class HelpLegacyRedirectHandler
{
    public function handle(Request $request): void
    {
        $act = $request->queryParam('act', '');

        if ($act === '') {
            return;
        }

        $url = match ($act) {
            'forum'       => '/help/forum/',
            'tags'        => '/help/',
            'my_smilies'  => '/help/smilies/my/',
            'smilies',
            'admsmilies',
            'usersmilies' => '/help/smilies/',
            'avatars'     => '/help/avatars/',
            default       => null,
        };

        if ($url !== null) {
            redirect($url, 301);
        }
    }
}
