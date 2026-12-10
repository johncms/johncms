<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Modules\Community\Application\UseCases\ViewAdministrationUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Modules\Community\Application\Services\CommunityUserRows;

final readonly class AdministrationController
{
    public function __construct(
        private NavChain $navChain,
        private CommunityUserRows $userRows,
        private ViewAdministrationUseCase $viewAdministrationUseCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $communityTitle = __('Community');
        $this->navChain->add($communityTitle, '/community/');


        $pageTitle = __('Administration');
        $this->navChain->add($pageTitle);

        $pagination = $this->paginationFactory->create($this->viewAdministrationUseCase->count());

        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $total = $pagination->getTotal();
        $list = $total > 0
            ? $this->viewAdministrationUseCase->getPage($pagination->getPerPage(), $pagination->getOffset())
            : [];

        $meta = new PageMeta($pageTitle, $pagination->getCurrentPage());

        return new ViewResponse(
            '@community/public/users.twig',
            [
                'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
                'canonical'   => $this->canonicalUrls->buildPaginated($request, '/community/administration/', $pagination->getCurrentPage()),
                'title'       => $meta->title,
                'page_title'  => $pageTitle,
                'description' => $meta->description,
                'total'       => $total,
                'list'        => $this->userRows->map($list),
            ]
        );
    }
}
