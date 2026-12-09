<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Controllers;

use Johncms\Modules\Community\Application\UseCases\ViewTopUseCase;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Modules\Community\Application\Services\CommunityUserRows;
use Johncms\Http\Request;

final readonly class CommunityTopController
{
    public function __construct(
        private NavChain $navChain,
        private CommunityUserRows $userRows,
        private ViewTopUseCase $viewTopUseCase,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $communityTitle = __('Community');
        $this->navChain->add($communityTitle, '/community/');


        $route = $request->attributes->all();
        $mod = (string) ($route['mod'] ?? '');
        $result = $this->viewTopUseCase->execute($mod);

        $this->navChain->add($result->pageTitle);
        $canonicalPath = '/community/top/' . ($result->activeTab === 'forum' ? '' : $result->activeTab . '/');

        return new ViewResponse(
            '@community/public/top.twig',
            [
                'title'      => $result->title,
                'canonical'  => $this->canonicalUrls->build($request, $canonicalPath),
                'page_title' => $result->pageTitle,
                'total'      => $result->total,
                'active_tab' => $result->activeTab,
                'tabs'       => $result->tabs,
                'list'       => $this->userRows->map($result->list),
            ]
        );
    }
}
