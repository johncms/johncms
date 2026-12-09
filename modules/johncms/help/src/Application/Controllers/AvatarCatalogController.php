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
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\HelpCanonicalPath;
use Johncms\Modules\Help\Application\UseCases\GetAvatarsUseCase;
use Johncms\NavChain;

final readonly class AvatarCatalogController
{
    public function __construct(
        private NavChain $navChain,
        private GetAvatarsUseCase $avatars,
        private HelpCanonicalPath $canonicalPath,
        private SiteBaseUrl $siteBaseUrl,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $title = __('Avatars');

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add($title, '/help/avatars/');

        $sets = $this->avatars->sets();

        return new ViewResponse(
            '@help/public/catalog.twig',
            [
                'title'      => $title,
                'canonical'  => $this->siteBaseUrl->resolve($request) . $this->canonicalPath->forPage('/help/avatars/'),
                'page_title' => $title,
                'kind'       => 'avatars',
                'sets'       => $sets,
                'total'      => array_sum(array_column($sets, 'count')),
                'personal'   => null,
            ]
        );
    }
}
