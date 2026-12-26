<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Access\LibraryPanelAccess;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionCards;
use Johncms\Modules\Library\Application\Sections\LibrarySectionRows;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryArticleCards;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Application\View\ArticleFormLinks;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\Response;

final readonly class SectionController
{
    public function __construct(
        private NavChain $navChain,
        private LibraryCategoryPathService $categoryPathService,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private LibraryAccess $libraryAccess,
        private ArticleFormLinks $formLinks,
        private LibraryMessages $messages,
        private LibrarySectionTreeReader $sectionTree,
        private LibrarySectionCards $sectionCards,
        private LibraryArticleCards $articleCards,
        private CanonicalUrlBuilder $canonicalUrls,
        private LibraryPanelAccess $panelAccess,
    ) {
    }

    public function __invoke(Request $request, string $categoryPath): ViewResponse
    {
        $category = $this->categoryPathService->findCategoryByPath($categoryPath);

        if ($category === null) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Library'),
                    'type'    => 'alert-danger',
                    'message' => __('Section does not exist'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $id = $category->id;

        $this->navChain->add(__('Library'), '/library/');
        $dirNav = new Tree($id);
        $dirNav->processNavPanel();
        $dirNav->printNavPanel();

        if ($category->dir) {
            return $this->renderSectionsList($request, $category);
        }

        return $this->renderBookList($request, $category);
    }

    private function renderSectionsList(Request $request, LibraryCategory $category): ViewResponse
    {
        $id = $category->id;
        $tree = $this->sectionTree->read();
        $children = $tree->children($id);

        $pagination = $this->paginationFactory->create(count($children));
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $meta = $this->pageMeta($category, $pagination->getCurrentPage());
        $page = array_slice($children, $pagination->getOffset(), $pagination->getPerPage());
        $canonical = $this->canonicalUrls->buildPaginated($request, $this->categoryPathService->getCategoryUrl($category), $pagination->getCurrentPage());

        return new ViewResponse('@library/public/sections.twig', [
            'title'       => $meta->title,
            'description' => $meta->description,
            'canonical'   => $canonical,
            'page_title'  => $category->name,
            'summary'     => (string) $category->description,
            'stat'        => [
                'sections' => count($children),
                'articles' => $tree->articlesWithin($id),
            ],
            'sections'    => $this->sectionCards->under($tree, $id, $page),
            'manage_url'  => $this->manageUrl($id),
            'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
            'message'     => $this->messages->pull(),
        ]);
    }

    private function renderBookList(Request $request, LibraryCategory $category): ViewResponse
    {
        $id = $category->id;
        $total = LibraryText::query()->where('cat_id', $id)->where(LibraryText::PUBLISHED)->count();

        $pagination = $this->paginationFactory->create($total);
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $meta = $this->pageMeta($category, $pagination->getCurrentPage());
        $openToMembers = (int) $category->user_add > 0;
        $writeUrl = $this->formLinks->create($id, $openToMembers);
        $canonical = $this->canonicalUrls->buildPaginated($request, $this->categoryPathService->getCategoryUrl($category), $pagination->getCurrentPage());

        $articles = LibraryText::query()
            ->select(['id', 'cat_id', 'slug', 'name', 'time', 'uploader', 'uploader_id', 'count_views', 'comm_count', 'announce'])
            ->where('cat_id', $id)
            ->where(LibraryText::PUBLISHED)
            ->orderByDesc('id')
            ->offset($pagination->getOffset())
            ->limit($pagination->getPerPage())
            ->get();

        return new ViewResponse('@library/public/articles.twig', [
            'title'       => $meta->title,
            'description' => $meta->description,
            'canonical'   => $canonical,
            'page_title'  => $category->name,
            'summary'     => (string) $category->description,
            'total'       => $total,
            'articles'    => $this->articleCards->present($articles),
            'id'          => $id,
            'write_url'   => $writeUrl,
            // A member is told why they may not write here; a guest is not, since signing in goes without saying.
            'closed'      => $writeUrl === '' && ! $openToMembers && $this->libraryAccess->mayWrite(),
            'manage_url'  => $this->manageUrl($id),
            'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
            'message'     => $this->messages->pull(),
        ]);
    }

    private function pageMeta(LibraryCategory $category, int $page): PageMeta
    {
        $own = $category->metaTags();

        return new PageMeta($own->title ?: $category->name . ' — ' . __('Library'), $page, $own->description);
    }

    /** The section in the panel; empty for those who do not manage it there. */
    private function manageUrl(int $id): string
    {
        return $this->panelAccess->allows() ? LibrarySectionRows::BASE_URL . '/' . $id . '/edit' : '';
    }
}
