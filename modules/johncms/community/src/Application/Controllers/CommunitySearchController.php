<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Community\Application\UseCases\ViewSearchUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Modules\Community\Application\Services\CommunityUserRows;
use Johncms\Http\Request;

final readonly class CommunitySearchController
{
    public function __construct(
        private NavChain $navChain,
        private CommunityUserRows $userRows,
        private ViewSearchUseCase $viewSearchUseCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $communityTitle = __('Community');
        $this->navChain->add($communityTitle, '/community/');


        $pageTitle = __('User Search');
        $this->navChain->add($pageTitle);

        $search = trim($request->queryParam('search', ''));
        $errors = $this->viewSearchUseCase->validate($search);
        $hasSearch = $search !== '' && $errors === [];

        $pagination = $this->paginationFactory->create($hasSearch ? $this->viewSearchUseCase->count($search) : 0);

        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $total = $pagination->getTotal();
        $list = $hasSearch && $total > 0
            ? $this->viewSearchUseCase->getPage($search, $pagination->getPerPage(), $pagination->getOffset())
            : [];

        $meta = new PageMeta($pageTitle, $pagination->getCurrentPage());
        $canonicalQuery = $hasSearch ? ['search' => $search] : [];

        return new ViewResponse(
            '@community/public/search.twig',
            [
                'title'        => $meta->title,
                'canonical'    => $this->canonicalUrls->buildPaginated(
                    $request,
                    '/community/search/',
                    $pagination->getCurrentPage(),
                    $canonicalQuery,
                ),
                'page_title'   => $pageTitle,
                'description'  => $meta->description,
                'search_query' => $search,
                'errors'       => $errors,
                'total'        => $total,
                'list'         => $this->userRows->map($list),
                'pagination'   => $pagination->hasPages() ? $pagination->render() : null,
            ]
        );
    }
}
