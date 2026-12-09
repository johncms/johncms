<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers;

use Johncms\Http\Request;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;

final readonly class ForumRulesController
{
    public function __construct(
        private NavChain $navChain,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $title = __('Forum rules');

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add($title);

        return new ViewResponse(
            '@help/public/forum-rules.twig',
            [
                'title'      => $title,
                'canonical'  => $this->canonicalUrls->build($request, '/help/forum/'),
                'page_title' => $title,
            ]
        );
    }
}
