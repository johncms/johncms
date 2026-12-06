<?php

declare(strict_types=1);

namespace Johncms\Modules\News\Application\Collections;

use Johncms\Modules\Collections\Application\DTO\CollectionRecordDTO;
use Johncms\Modules\News\Application\DTO\NewsQueryDTO;
use Johncms\Modules\News\Application\DTO\NewsArticleViewDTO;
use Johncms\Modules\News\Application\DTO\NewsSectionViewDTO;
use Johncms\Sitemap\SitemapUrlEntry;

interface NewsReadServiceInterface
{
    public function collection(): CollectionRecordDTO;

    /**
     * One page of the list, without counting the whole of it: a caller that pages through the
     * list counts it once with count(), before it knows which page to read.
     *
     * @return list<NewsArticleViewDTO>
     */
    public function articles(NewsQueryDTO $query = new NewsQueryDTO()): array;

    public function count(NewsQueryDTO $query = new NewsQueryDTO()): int;

    public function findById(int $itemId): ?NewsArticleViewDTO;

    /** Whether findById() finds the article at the moment, without reading it. */
    public function isVisible(int $itemId): bool;

    /**
     * The articles findById() does not find at the moment: drafts, scheduled, in a hidden section.
     *
     * @return list<int>
     */
    public function hiddenIds(): array;

    public function findByCode(string $category, string $code): ?NewsArticleViewDTO;

    public function preview(int $itemId): ?NewsArticleViewDTO;

    /** @return list<NewsSectionViewDTO> */
    public function sections(?int $parentId = null): array;

    /**
     * Other news of the article's section, topped up with the latest news of the site.
     *
     * @return list<NewsArticleViewDTO>
     */
    public function related(NewsArticleViewDTO $article, int $limit): array;

    /**
     * The most viewed news of the last days, topped up with the most viewed of all time.
     *
     * @param list<int> $exclude Article ids to leave out.
     * @return list<NewsArticleViewDTO>
     */
    public function popular(int $days, int $limit, array $exclude = []): array;

    public function section(int $sectionId): ?NewsSectionViewDTO;

    /** Root resolves to null; a missing or hidden path throws NewsItemNotFoundException. */
    public function resolveSection(string $category): ?NewsSectionViewDTO;

    /** @return list<NewsSectionViewDTO> */
    public function breadcrumbs(int $sectionId): array;

    /** @return list<NewsArticleViewDTO> */
    public function homepage(): array;

    public function countNew(int $days): int;

    /** @return iterable<SitemapUrlEntry> */
    public function sitemap(string $homeUrl): iterable;

    /** Counts the view of an article read for this visitor, once per session. */
    public function registerView(NewsArticleViewDTO $article): void;

    /** @return array{title: string, page_title: string, description: string, keywords: string} */
    public function rootMetadata(): array;

    /** The short description of the main page of the news, plain text; empty when none is set. */
    public function rootSummary(): string;
}
