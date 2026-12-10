<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Request;
use Johncms\Modules\Community\Application\UseCases\ViewIndexUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Modules\ModuleRegistry;

final readonly class CommunityIndexController
{
    public function __construct(
        private NavChain $navChain,
        private ModuleRegistry $modules,
        private ViewIndexUseCase $viewIndexUseCase,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $title = __('Users');
        $this->navChain->add($title, '/community/');


        $result = $this->viewIndexUseCase->execute();

        return new ViewResponse(
            '@community/public/index.twig',
            [
                'title'      => $result->title,
                'canonical'  => $this->canonicalUrls->build($request, '/community/'),
                'page_title' => $result->pageTitle,
                'show_online' => isset($this->modules->enabled()['johncms/online']),
                'counters'   => [
                    'usersCount'    => $result->usersCount,
                    'newUsersCount' => $result->newUsersCount,
                    'adminCount'    => $result->adminCount,
                    'birthDays'     => $result->birthDays,
                ],
            ]
        );
    }
}
