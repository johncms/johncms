<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryArticleCards;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\NavChain;

final readonly class NewArticlesController
{
    public function __construct(
        private NavChain $navChain,
        private LibraryTextRepositoryInterface $repository,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryArticleCards $articleCards,
        private LibraryToolbar $toolbar,
        private SiteBaseUrl $siteBaseUrl,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $total = $this->repository->countNew();

        $pagination = $this->paginationFactory->create($total);
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $pageTitle = __('New Articles');
        $meta = new PageMeta($pageTitle . ' — ' . __('Library'), $pagination->getCurrentPage());

        $this->navChain->add(__('Library'), '/library/');
        $this->navChain->add($pageTitle);

        $texts = $total ? $this->repository->getNew($pagination->getCurrentPage(), $pagination->getPerPage()) : [];

        return new ViewResponse('@library/public/new.twig', [
            'title'       => $meta->title,
            'canonical'   => $this->canonical($request, $pagination->getCurrentPage()),
            'page_title'  => $pageTitle,
            'description' => $meta->description,
            'total'       => $total,
            'articles'    => $this->articleCards->present($texts, $this->sectionTree->read()),
            'toolbar'     => $this->toolbar->data('new'),
            'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
        ]);
    }

    private function canonical(Request $request, int $page): string
    {
        return $this->siteBaseUrl->resolve($request) . '/library/new' . ($page > 1 ? '?page=' . $page : '');
    }
}
