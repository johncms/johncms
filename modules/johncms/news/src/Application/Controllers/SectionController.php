<?php

declare(strict_types=1);

namespace Johncms\Modules\News\Application\Controllers;

use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\News\Application\Collections\NewsReadServiceInterface;
use Johncms\Modules\News\Application\DTO\NewsQueryDTO;
use Johncms\Modules\News\Application\Exceptions\NewsItemNotFoundException;
use Johncms\NavChain;

final readonly class SectionController
{
    public function __construct(
        private NewsReadServiceInterface $news,
        private NavChain $navChain,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function index(Request $request, string $category = ''): ViewResponse
    {
        $this->navChain->add(d__('news', 'News'), '/news/');
        try {
            $section = $this->news->resolveSection($category);
        } catch (NewsItemNotFoundException) {
            throw new PageNotFoundException();
        }
        if ($section !== null) {
            foreach ($this->news->breadcrumbs($section->record->id) as $crumb) {
                $this->navChain->add($crumb->record->name, $crumb->url);
            }
        }
        $id = $section?->record->id;
        $total = $this->news->count(new NewsQueryDTO(sectionId: $id));
        $pagination = $this->paginationFactory->create($total);
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $canonicalPath = $section->url ?? '/news/';
        $canonical = $this->canonicalUrls->buildPaginated($request, $canonicalPath, $pagination->getCurrentPage());

        $articles = $this->news->articles(new NewsQueryDTO(sectionId: $id, limit: $pagination->getPerPage(), offset: $pagination->getOffset()));
        $metadata = $section?->metadata() ?? $this->news->rootMetadata();
        if ($section === null) {
            $meta = new PageMeta($metadata['title'], $pagination->getCurrentPage(), $metadata['description']);
            $metadata['title'] = $meta->title;
            $metadata['description'] = $meta->description;
        }

        return new ViewResponse('@news/public/index.twig', $metadata + [
            'canonical' => $canonical,
            'sections' => array_map(static fn ($entry): array => $entry->toTemplate(), $this->news->sections($id)),
            'articles' => array_map(static fn ($entry): array => $entry->toTemplate(), $articles),
            'articles_total' => $total,
            'summary' => $section !== null ? $section->summary : $this->news->rootSummary(),
            'pagination' => $pagination->hasPages() ? $pagination->render(withRange: true) : null, 'current_section' => $section?->toTemplate(),
            'workspace_url' => '/admin/collections/' . $this->news->collection()->id . '/items',
        ]);
    }
}
