<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\View\LibraryArticleCards;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\Response;

final readonly class TagsController
{
    public function __construct(
        private NavChain $navChain,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryArticleCards $articleCards,
        private LibraryToolbar $toolbar,
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->navChain->add(__('Library'), '/library/');
        $this->navChain->add(__('Tags'));

        $tag = trim($request->queryParam('tag', ''));

        if ($tag === '') {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'    => __('Tags'),
                    'type'     => 'alert-info',
                    'message'  => __('The list is empty'),
                    'back_url' => '/library/',
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $articleIds = (new Hashtags(0))->getAllTagStats($tag) ?? [];
        $total = count($articleIds);

        $pagination = $this->paginationFactory->create($total);
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $pageTitle = __('Articles tagged: %s', $tag);
        $meta = new PageMeta($pageTitle . ' — ' . __('Library'), $pagination->getCurrentPage());
        $canonicalQuery = ['tag' => $tag];
        if ($pagination->getCurrentPage() > 1) {
            $canonicalQuery['page'] = $pagination->getCurrentPage();
        }
        $canonical = $this->siteBaseUrl->resolve($request);
        $canonical .= $this->queryStringBuilder->build(
            path:        '/library/tags',
            queryParams: [],
            addParams:   $canonicalQuery,
        );

        $ids = array_map('intval', array_slice($articleIds, $pagination->getOffset(), $pagination->getPerPage()));
        $articles = LibraryText::query()
            ->select(['id', 'cat_id', 'slug', 'name', 'announce', 'time', 'uploader', 'uploader_id', 'count_views', 'comm_count'])
            ->whereIn('id', $ids)
            ->where('premod', 1)
            ->get()
            ->sortBy(static fn (LibraryText $article): int => (int) array_search((int) $article->getKey(), $ids, true));

        return new ViewResponse('@library/public/tags.twig', [
            'title'       => $meta->title,
            'page_title'  => $pageTitle,
            'description' => $meta->description,
            'canonical'   => $canonical,
            'tag'         => $tag,
            'total'       => $total,
            'articles'    => $this->articleCards->present($articles, $this->sectionTree->read()),
            'toolbar'     => $this->toolbar->data(),
            'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
        ]);
    }
}
