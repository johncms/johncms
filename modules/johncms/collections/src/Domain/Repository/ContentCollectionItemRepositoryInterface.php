<?php

declare(strict_types=1);

namespace Johncms\Modules\Collections\Domain\Repository;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Collections\Domain\Models\ContentCollectionItem;
use Johncms\Modules\Collections\Domain\Query\ContentCollectionItemQuery;
use Johncms\Modules\Collections\Domain\ValueObjects\ItemListFilter;
use Johncms\Modules\Collections\Domain\Services\SectionTree;

interface ContentCollectionItemRepositoryInterface
{
    /**
     * Central selection method: returns items matching the query specification.
     *
     * @return Collection<int, ContentCollectionItem>
     */
    public function findItems(ContentCollectionItemQuery $query): Collection;

    public function countItems(ContentCollectionItemQuery $query): int;

    /** @return Collection<int, ContentCollectionItem> */
    public function getNameMatches(int $collectionId, string $term, int $limit): Collection;

    /** @return list<int> Who created the items of the collection, the most productive first. */
    public function getAuthors(int $collectionId, int $limit): array;

    /**
     * Items published at the moment, counted by the section they lie in directly.
     *
     * @return array<int, array{items: int, last_published_at: string}> Keyed by section id; the date is UTC.
     */
    public function getPublishedSectionStats(int $collectionId, DateTimeImmutable $at, ?SectionTree $sections = null): array;

    /**
     * @param list<int> $ids
     * @return array<int, string> Names keyed by item id; an item that is gone is left out.
     */
    public function getNames(array $ids): array;

    public function findById(int $id): ?ContentCollectionItem;

    public function findForUpdate(int $id): ?ContentCollectionItem;

    public function findByCodeForUpdate(int $collectionId, ?int $sectionId, string $code): ?ContentCollectionItem;

    /**
     * Load an item together with its custom field values (values.field eager loaded).
     */
    public function findWithValues(int $id): ?ContentCollectionItem;

    public function findWithValuesForUpdate(int $id): ?ContentCollectionItem;

    /** The collection and its sections are read here unless the caller has them. */
    public function incrementViews(int $id, ?int $collectionId = null, ?SectionTree $sections = null): bool;

    public function findByCode(int $collectionId, ?int $sectionId, string $code): ?ContentCollectionItem;

    /**
     * Find an item by code that is currently published (active + within the
     * active_from/active_to window), with its values eager loaded. For the public site.
     */
    public function findVisibleById(int $collectionId, int $id, ?SectionTree $sections = null): ?ContentCollectionItem;

    /** Whether findVisibleById() finds the item, without loading it. */
    public function isVisible(int $collectionId, int $id, ?SectionTree $sections = null): bool;

    /**
     * The items of the collection a visitor does not see at the moment: switched off, not yet or
     * no longer published, in a hidden section, or all of them while the collection is off.
     *
     * @return list<int>
     */
    public function getHiddenIds(int $collectionId, DateTimeImmutable $at, ?SectionTree $sections = null): array;

    public function findVisibleByIdForUpdate(int $collectionId, int $id): ?ContentCollectionItem;

    public function findVisibleByCode(int $collectionId, ?int $sectionId, string $code, ?SectionTree $sections = null): ?ContentCollectionItem;

    /**
     * Lazily iterate published items of a collection for the sitemap.
     *
     * @return iterable<ContentCollectionItem>
     */
    public function getVisibleForSitemap(int $collectionId, ?DateTimeImmutable $at = null): iterable;

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): ContentCollectionItem;

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(int $id, array $attributes): void;

    public function delete(int $id): void;

    /** @param list<int>|null $sectionIds
     * @return Collection<int, ContentCollectionItem>
     */
    public function getForDeletion(int $collectionId, ?array $sectionIds, bool $forUpdate = false): Collection;

    /** @param list<int> $sectionIds */
    public function hasForeignItemsInSectionsForUpdate(int $collectionId, array $sectionIds): bool;

    /**
     * The items of the list of the panel: whatever their window, narrowed by the filter.
     *
     * @param list<int>|null $sectionIds The sections they may stand in, worked out by the caller
     *                                   from the tree: null for any, ItemListFilter::WITHOUT_SECTION
     *                                   among them for the items outside every section.
     */
    public function countForPanel(int $collectionId, ItemListFilter $filter, ?array $sectionIds, DateTimeInterface $now): int;

    /**
     * A page of them, in the order of the collection, each with its values and section.
     *
     * @param list<int>|null $sectionIds As for countForPanel().
     * @return Collection<int, ContentCollectionItem>
     */
    public function getForPanel(int $collectionId, ItemListFilter $filter, ?array $sectionIds, DateTimeInterface $now, int $limit, int $offset): Collection;
}
