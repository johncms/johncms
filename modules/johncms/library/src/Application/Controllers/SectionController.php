<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionCards;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryArticleCards;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\Response;

final readonly class SectionController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private LibraryCategoryPathService $categoryPathService,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private LibraryAccess $libraryAccess,
        private LibraryMessages $messages,
        private LibrarySectionTreeReader $sectionTree,
        private LibrarySectionCards $sectionCards,
        private LibraryArticleCards $articleCards,
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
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

        $isAdmin = $this->accessChecker->allows(LibraryPermissions::MODERATE);

        if ($category->dir) {
            return $this->renderSectionsList($request, $category, $isAdmin);
        }

        return $this->renderBookList($request, $category, $isAdmin);
    }

    private function renderSectionsList(Request $request, LibraryCategory $category, bool $isAdmin): ViewResponse
    {
        $id = $category->id;
        $tree = $this->sectionTree->read();
        $children = $tree->children($id);

        $pagination = $this->paginationFactory->create(count($children));
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $meta = new PageMeta($category->name . ' — ' . __('Library'), $pagination->getCurrentPage());
        $page = array_slice($children, $pagination->getOffset(), $pagination->getPerPage());
        $canonical = $this->canonical($request, $this->categoryPathService->getCategoryUrl($category), $pagination->getCurrentPage());

        return new ViewResponse('@library/public/sections.twig', [
            'title'      => $meta->title,
            'canonical'  => $canonical,
            'page_title' => $category->name,
            'summary'    => (string) $category->description,
            'stat'       => [
                'sections' => count($children),
                'articles' => $tree->articlesWithin($id),
            ],
            'sections'   => $this->sectionCards->under($tree, $id, $page),
            'can_manage' => $isAdmin,
            'id'         => $id,
            'deletion'   => $isAdmin ? $tree->deletion($id) : null,
            'pagination' => $pagination->hasPages() ? $pagination->render() : null,
            'message'    => $this->messages->pull(),
        ]);
    }

    private function renderBookList(Request $request, LibraryCategory $category, bool $isAdmin): ViewResponse
    {
        $id = $category->id;
        $total = LibraryText::query()->where('cat_id', $id)->where('premod', 1)->count();

        $pagination = $this->paginationFactory->create($total);
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $meta = new PageMeta($category->name . ' — ' . __('Library'), $pagination->getCurrentPage());
        $openToMembers = (int) $category->user_add > 0;
        $canonical = $this->canonical($request, $this->categoryPathService->getCategoryUrl($category), $pagination->getCurrentPage());

        $articles = LibraryText::query()
            ->select(['id', 'cat_id', 'slug', 'name', 'time', 'uploader', 'uploader_id', 'count_views', 'comm_count', 'announce'])
            ->where('cat_id', $id)
            ->where('premod', 1)
            ->orderByDesc('id')
            ->offset($pagination->getOffset())
            ->limit($pagination->getPerPage())
            ->get();

        return new ViewResponse('@library/public/articles.twig', [
            'title'      => $meta->title,
            'canonical'  => $canonical,
            'page_title' => $category->name,
            'summary'    => (string) $category->description,
            'total'      => $total,
            'articles'   => $this->articleCards->present($articles),
            'id'         => $id,
            'can_write'  => $isAdmin || ($openToMembers && $this->libraryAccess->mayWrite()),
            // A member is told why they may not write here; a guest is not, since signing in goes without saying.
            'closed'     => ! $isAdmin && ! $openToMembers && $this->libraryAccess->mayWrite(),
            'can_manage' => $isAdmin,
            'deletion'   => $isAdmin ? $this->sectionTree->read()->deletion($id) : null,
            'pagination' => $pagination->hasPages() ? $pagination->render() : null,
            'message'    => $this->messages->pull(),
        ]);
    }

    private function canonical(Request $request, string $path, int $page): string
    {
        $canonical = $this->siteBaseUrl->resolve($request);
        $canonical .= $this->queryStringBuilder->build(
            path:        $path,
            queryParams: [],
            addParams:   $page > 1 ? ['page' => $page] : [],
        );

        return $canonical;
    }
}
