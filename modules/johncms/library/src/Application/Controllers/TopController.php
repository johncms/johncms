<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryArticleCards;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\NavChain;

/**
 * The best articles by the readings, the score or the comments.
 */
final readonly class TopController
{
    private const int LIMIT = 20;

    public function __construct(
        private NavChain $navChain,
        private LibraryTextRepositoryInterface $repository,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryArticleCards $articleCards,
        private LibraryToolbar $toolbar,
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $sort = $request->queryParam('sort', 'read');
        $sort = in_array($sort, ['read', 'rating', 'comm'], true) ? $sort : 'read';

        $pageTitle = __('Rating articles');
        $meta = new PageMeta($pageTitle . ' — ' . __('Library'), 1);
        $canonical = $this->siteBaseUrl->resolve($request);
        $canonical .= $this->queryStringBuilder->build(
            path:        '/library/top',
            queryParams: [],
            addParams:   $sort === 'read' ? [] : ['sort' => $sort],
        );

        $this->navChain->add(__('Library'), '/library/');
        $this->navChain->add($pageTitle);

        $texts = match ($sort) {
            'rating' => $this->repository->getTopByRating(self::LIMIT),
            'comm'   => $this->repository->getTopByField('comm_count', self::LIMIT),
            default  => $this->repository->getTopByField('count_views', self::LIMIT),
        };

        return new ViewResponse('@library/public/top.twig', [
            'title'       => $meta->title,
            'page_title'  => $pageTitle,
            'description' => $meta->description,
            'canonical'   => $canonical,
            'sorts'       => [
                ['label' => __('Most readings'), 'url' => '/library/top',             'active' => $sort === 'read'],
                ['label' => __('By rating'),     'url' => '/library/top?sort=rating', 'active' => $sort === 'rating'],
                ['label' => __('By comments'),   'url' => '/library/top?sort=comm',   'active' => $sort === 'comm'],
            ],
            'articles'    => $this->articleCards->present($texts, $this->sectionTree->read()),
            'toolbar'     => $this->toolbar->data('top'),
        ]);
    }
}
