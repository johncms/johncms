<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\View\ViewResponse;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Album\Application\Services\AlbumFeedNavigation;
use Johncms\Modules\Album\Application\UseCases\GetTopUseCase;
use Johncms\Modules\Album\Domain\Enums\TopFilter;
use Johncms\NavChain;

final readonly class TopController
{
    public function __construct(
        private NavChain $navChain,
        private GetTopUseCase $useCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private AlbumFeedNavigation $feeds,
    ) {
    }

    public function __invoke(?string $filter = null): ViewResponse
    {
        $topFilter = TopFilter::fromSlug($filter);

        $title = $topFilter->title();
        $this->navChain->add(__('Albums'), '/album');
        $this->navChain->add($title);

        $pagination = $this->paginationFactory->create($this->useCase->count($topFilter));

        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $total = $pagination->getTotal();
        $photos = $total > 0
            ? $this->useCase->getPage($topFilter, $pagination->getPerPage(), $pagination->getOffset())
            : [];

        $meta = new PageMeta($title, $pagination->getCurrentPage());
        return new ViewResponse(
            '@album/public/top.twig',
            [
                'title'      => $meta->title,
                'page_title' => $title,
                'photos'     => $photos,
                'total'      => $total,
                'pager'      => $pagination->hasPages() ? $pagination->render() : null,
                'filters'    => $this->feeds->items($topFilter),
                'filter'     => $topFilter->slug() ?? 'new',
                'first'      => $pagination->getOffset() + 1,
                'last'       => min($pagination->getOffset() + $pagination->getPerPage(), $total),
            ]
        );
    }
}
