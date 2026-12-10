<?php

declare(strict_types=1);

namespace Johncms\Modules\Collections\Application\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Johncms\Database\Migrations\PendingMigrations;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Collections\Application\DTO\PublicItemDTO;
use Johncms\Modules\Collections\Application\Services\CollectionCodeCacheInterface;
use Johncms\Modules\Collections\Application\Services\ItemContentFormatter;
use Johncms\Modules\Collections\Application\UseCases\GetPublicItemUseCase;
use Johncms\Modules\Collections\Application\UseCases\ListPublicItemsUseCase;
use Johncms\Modules\Collections\Domain\Models\ContentCollection;
use Johncms\Modules\Collections\Domain\Repository\ContentCollectionRepositoryInterface;
use Johncms\Modules\Collections\Domain\Repository\ContentCollectionSectionRepositoryInterface;
use Johncms\NavChain;

/**
 * Public URL resolver: the low-priority catch-all that maps root URLs to
 * collections (`/blog`, `/blog/tech`, `/blog/tech/hello.html`). It is also the
 * 404 path for every otherwise-unmatched URL.
 */
final readonly class CollectionRouterController
{
    public function __construct(
        private NavChain $navChain,
        private CollectionCodeCacheInterface $codeCache,
        private ContentCollectionRepositoryInterface $collectionRepository,
        private ContentCollectionSectionRepositoryInterface $sectionRepository,
        private ListPublicItemsUseCase $listItems,
        private GetPublicItemUseCase $getItem,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private ItemContentFormatter $content,
        private PendingMigrations $migrations,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request, string $route): ViewResponse
    {
        // The catch-all answers every unknown address, and a schema waiting for its migrations
        // cannot be asked which of them exist.
        if ($this->migrations->countFor('collections') > 0) {
            $this->notFound();
        }

        $segments = array_values(array_filter(explode('/', $route), static fn (string $s): bool => $s !== ''));
        if ($segments === []) {
            $this->notFound();
        }

        $code = array_shift($segments);
        $map = $this->codeCache->map();
        if (! isset($map[$code])) {
            $this->notFound();
        }

        $collection = $this->collectionRepository->findById($map[$code]);
        if ($collection === null || ! $collection->active || ! $collection->public || $collection->owner_module !== null) {
            $this->notFound();
        }

        $last = end($segments);
        if (is_string($last) && str_ends_with($last, '.html')) {
            array_pop($segments);
            $sectionId = $this->resolveSection($collection->id, $segments);
            if ($sectionId === false) {
                $this->notFound();
            }

            return $this->renderDetail($request, $collection, $sectionId, substr($last, 0, -5));
        }

        $sectionId = $this->resolveSection($collection->id, $segments);
        if ($sectionId === false) {
            $this->notFound();
        }

        return $this->renderListing($request, $collection, $sectionId);
    }

    /**
     * Active child sections of the current level as navigation links.
     *
     * @return list<array{name: string, url: string}>
     */
    private function childSectionRows(int $collectionId, ?int $sectionId, string $basePath): array
    {
        $rows = [];
        foreach ($this->sectionRepository->getActiveChildren($collectionId, $sectionId) as $section) {
            $rows[] = ['name' => $section->name, 'url' => $basePath . $section->code . '/'];
        }

        return $rows;
    }

    /**
     * Walks the section path by code. Returns the resolved section id, null for
     * the collection root, or false when a segment does not resolve.
     *
     * @param list<string> $segments
     */
    private function resolveSection(int $collectionId, array $segments): int|null|false
    {
        $parent = null;
        foreach ($segments as $segment) {
            $section = $this->sectionRepository->findByCode($collectionId, $parent, $segment);
            if ($section === null || ! $section->active) {
                return false;
            }
            $parent = $section->id;
        }

        return $parent;
    }

    private function renderListing(Request $request, ContentCollection $collection, ?int $sectionId): ViewResponse
    {
        $at = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $perPage = isset($collection->settings['per_page']) ? (int) $collection->settings['per_page'] : null;
        $pagination = $this->paginationFactory->create($this->listItems->count($collection->id, $sectionId, $at), $perPage);

        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $items = $this->listItems->getPage($collection->id, $sectionId, $pagination->getPerPage(), $pagination->getOffset(), $at);
        $title = $this->breadcrumbs($collection, $sectionId);

        $section = $sectionId !== null ? $this->sectionRepository->findById($sectionId) : null;
        $metadata = $section->metadata ?? [];
        $text = static fn (string $key): string => is_string($metadata[$key] ?? null) ? $metadata[$key] : '';
        // The root of a collection is titled by its name once, not as a section of itself.
        $meta = new PageMeta(
            $this->content->plain($text('meta_title')) ?: $this->content->plain($section !== null ? $title . ' — ' . $collection->name : $title),
            $pagination->getCurrentPage(),
            $this->content->plain($text('meta_description') ?: ($section?->description ?: $collection->description))
        );

        // The root listing shows items from every section, so each URL must use the
        // item's own section path rather than the current listing path.
        $sectionPaths = $this->resolveSectionPaths($items);

        return new ViewResponse(
            '@collections/public/listing.twig',
            [
                'title'       => $meta->title,
                'page_title'  => $title,
                'description' => $meta->description,
                'canonical'   => $this->canonicalUrls->buildPaginated(
                    request: $request,
                    path:    $this->path($collection, $sectionId),
                    page:    $pagination->getCurrentPage(),
                ),
                'keywords'    => $this->content->plain($text('meta_keywords')),
                'sections'    => $this->childSectionRows($collection->id, $sectionId, $this->path($collection, $sectionId)),
                'items'       => array_map(fn (PublicItemDTO $item): array => [
                    'name'    => $item->name,
                    'preview' => $item->previewText,
                    'url'     => '/' . $collection->code
                        . ($item->sectionId !== null ? $sectionPaths[$item->sectionId] : '')
                        . '/' . $item->code . '.html',
                ], $items),
                'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
            ]
        );
    }

    /**
     * Builds a map of section id => "/code/subcode" path for the sections
     * referenced by the given items, resolving each distinct section only once.
     *
     * @param list<PublicItemDTO> $items
     * @return array<int, string>
     */
    private function resolveSectionPaths(array $items): array
    {
        $paths = [];
        foreach ($items as $item) {
            if ($item->sectionId === null || isset($paths[$item->sectionId])) {
                continue;
            }

            $path = '';
            foreach ($this->sectionRepository->getPathTo($item->sectionId) as $section) {
                $path .= '/' . $section->code;
            }
            $paths[$item->sectionId] = $path;
        }

        return $paths;
    }

    private function renderDetail(Request $request, ContentCollection $collection, ?int $sectionId, string $code): ViewResponse
    {
        $detail = $this->getItem->execute($collection->id, $sectionId, $code);
        if ($detail === null) {
            $this->notFound();
        }

        $this->breadcrumbs($collection, $sectionId);
        $this->navChain->add($detail->name);

        $meta = new PageMeta($detail->metaTitle ?: $this->content->plain($detail->name . ' — ' . $collection->name), 1, $detail->metaDescription);

        return new ViewResponse(
            '@collections/public/detail.twig',
            [
                'title'       => $meta->title,
                'page_title'  => $detail->name,
                'description' => $meta->description,
                'canonical'   => $this->canonicalUrls->build($request, $this->path($collection, $sectionId) . $code . '.html'),
                'keywords'    => $detail->metaKeywords,
                'item'        => $detail,
            ]
        );
    }

    /**
     * Adds the collection and section path to the breadcrumb chain and returns the
     * current level title (section name, or collection name at the root).
     */
    private function breadcrumbs(ContentCollection $collection, ?int $sectionId): string
    {
        $url = '/' . $collection->code . '/';
        $this->navChain->add($collection->name, $url);
        $title = $collection->name;

        if ($sectionId !== null) {
            foreach ($this->sectionRepository->getPathTo($sectionId) as $section) {
                $url .= $section->code . '/';
                $this->navChain->add($section->name, $url);
                $title = $section->name;
            }
        }

        return $title;
    }

    /** The address of a level: the codes of the collection and its sections, with the closing slash of a page. */
    private function path(ContentCollection $collection, ?int $sectionId): string
    {
        $path = '/' . $collection->code . '/';
        if ($sectionId !== null) {
            foreach ($this->sectionRepository->getPathTo($sectionId) as $section) {
                $path .= $section->code . '/';
            }
        }

        return $path;
    }

    private function notFound(): never
    {
        pageNotFound();
    }
}
