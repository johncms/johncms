<?php

declare(strict_types=1);

namespace Johncms\Modules\News\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Collections\Domain\Query\CollectionTextSearchDTO;
use Johncms\Modules\News\Application\Collections\NewsReadServiceInterface;
use Johncms\Modules\News\Application\DTO\NewsQueryDTO;
use Johncms\NavChain;

final readonly class SearchController
{
    public function __construct(
        private NewsReadServiceInterface $news,
        private NavChain $navChain,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function index(Request $request): ViewResponse
    {
        return $this->search($request, false);
    }

    public function byTags(Request $request): ViewResponse
    {
        return $this->search($request, true);
    }

    private function search(Request $request, bool $tags): ViewResponse
    {
        $this->navChain->add(d__('news', 'News'), '/news/');
        $title = $tags ? d__('news', 'Search by tags') : d__('news', 'Search');
        $this->navChain->add($title);
        $query = trim($request->queryParam($tags ? 'tag' : 'query'));
        $term = $tags ? $query : CollectionTextSearchDTO::normalizeTerm($query);
        $articles = [];
        $pagination = null;
        $total = null;
        $page = 1;
        if ($term !== '') {
            $spec = new NewsQueryDTO(search: $tags ? '' : $term, tag: $tags ? $term : null);
            $total = $this->news->count($spec);
            $pager = $this->paginationFactory->create($total);
            $pageRedirect = $this->paginationGuard->redirect($pager);
            if ($pageRedirect !== null) {
                redirect($pageRedirect->url, $pageRedirect->status);
            }
            $articles = array_map(
                static fn ($entry): array => $entry->toTemplate(),
                $this->news->articles(new NewsQueryDTO(search: $spec->search, tag: $spec->tag, limit: $pager->getPerPage(), offset: $pager->getOffset()))
            );
            $pagination = $pager->hasPages() ? $pager->render(withRange: true) : null;
            $page = $pager->getCurrentPage();
        }

        // The articles of a tag are a page of their own, named by the tag and kept in the index.
        // A text search is not: its address names the form alone and the page stays out of the index.
        $path = $tags ? '/news/search_tags/' : '/news/search/';
        $meta = new PageMeta($tags && $term !== '' ? $term . ' — ' . $title : $title, $page);
        $canonical = $tags && $term !== ''
            ? $this->canonicalUrls->buildPaginated(request: $request, path: $path, page: $page, queryParams: ['tag' => $term])
            : $this->canonicalUrls->build($request, $path);
        return new ViewResponse('@news/public/search.twig', array_replace($this->news->rootMetadata(), [
            'title' => $meta->title, 'page_title' => $title, 'query' => $query, 'articles' => $articles, 'pagination' => $pagination, 'total' => $total,
            'description' => $meta->description, 'canonical' => $canonical, 'noindex' => ! $tags,
            'form_action' => $path, 'form_field' => $tags ? 'tag' : 'query',
            'form_placeholder' => $tags ? d__('news', 'Enter a tag') : d__('news', 'Search query'),
        ]));
    }
}
