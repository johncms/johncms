<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\Articles\ArticleListRows;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryAdminTabs;
use Johncms\Modules\Library\Domain\Enums\ArticleListStatus;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\NavChain;

/**
 * Every article of the library, searched and narrowed to a section or a status.
 *
 * The page is a live list: as a search is typed or a filter is picked, its script asks the same
 * address again and puts the parts that changed in place (library::admin/articles/live). Without
 * the script the same links and form work as plain pages.
 */
final readonly class ArticleListController
{
    public function __construct(
        private NavChain $navChain,
        private LibraryTextRepositoryInterface $articles,
        private LibrarySectionTreeReader $sectionTree,
        private ArticleListControls $controls,
        private ArticleListRows $rows,
        private LibraryAdminTabs $tabs,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $filter = $this->controls->fromQuery($request->query->all());
        $tree = $this->sectionTree->read();
        // A section with those under it; one that is gone narrows to nothing rather than to everything.
        $sections = $filter->sectionId > 0 ? [$filter->sectionId, ...$tree->descendants($filter->sectionId)] : null;

        $pagination = $this->paginationFactory->create($this->articles->countForPanel($filter->search, $sections, $filter->status));
        $redirect = $this->paginationGuard->redirect($pagination);
        if ($redirect !== null) {
            redirect($redirect->url, $redirect->status);
        }

        $articles = $this->articles->getForPanel(
            $filter->search,
            $sections,
            $filter->status,
            $pagination->getPerPage(),
            $pagination->getOffset(),
        );

        $data = [
            'controls'   => $this->controls->map($filter, $tree),
            'search'     => $filter->search,
            // The script asks the same address as the page, so it is the list as it is seen.
            'rows'       => $this->rows->map($articles, $tree, $this->controls->returnUrl($request->getRequestUri())),
            'total'      => $pagination->getTotal(),
            'pagination' => $pagination->render(),
            // The queue of the moderators: offered over the list, published at once when it is shown.
            'queue'      => [
                'count'           => $this->articles->countAwaitingModeration(),
                'shown'           => $filter->status === ArticleListStatus::AWAITING,
                'url'             => ArticleListControls::AWAITING_URL,
                'publish_all_url' => ArticleActionsController::PUBLISH_ALL_URL,
            ],
        ];

        if ($request->isXmlHttpRequest()) {
            return new ViewResponse('@library/admin/articles/live.twig', $data);
        }

        $heading = __('Library');
        $title = __('Articles');
        $this->navChain->add($heading, SectionListController::URL);
        $this->navChain->add($title);

        return new ViewResponse('@library/admin/articles.twig', $data + [
            'title'           => new PageMeta($title . ' — ' . $heading, $pagination->getCurrentPage())->title,
            'page_title'      => $heading,
            'module_menu'     => [SectionListController::URL => true],
            'tabs'            => $this->tabs->build(LibraryAdminTabs::ARTICLES),
            'library_url'     => '/library/',
            'write_url'       => ArticleListControls::newUrl(),
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
