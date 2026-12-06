<?php

declare(strict_types=1);

namespace Johncms\Modules\Collections\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Expression;
use Johncms\Modules\Collections\Domain\Enums\FieldType;
use Johncms\Modules\Collections\Domain\Enums\ItemStatus;
use Johncms\Modules\Collections\Domain\Models\ContentCollection;
use Johncms\Modules\Collections\Domain\Models\ContentCollectionItem;
use Johncms\Modules\Collections\Domain\Models\ContentCollectionSection;
use Johncms\Modules\Collections\Domain\Query\CollectionFieldDefinition;
use Johncms\Modules\Collections\Domain\Query\CollectionTextSearchDTO;
use Johncms\Modules\Collections\Domain\Query\ContentCollectionItemQuery;
use Johncms\Modules\Collections\Domain\Repository\ContentCollectionFieldRepositoryInterface;
use Johncms\Modules\Collections\Domain\Repository\ContentCollectionItemRepositoryInterface;
use Johncms\Modules\Collections\Domain\Services\CollectionTextNormalizer;
use Johncms\Modules\Collections\Domain\Services\SectionTree;
use Johncms\Modules\Collections\Domain\ValueObjects\ItemListFilter;
use Johncms\Modules\Collections\Infrastructure\Persistence\Query\CollectionPublicationQuery;
use Johncms\Modules\Collections\Infrastructure\Persistence\Query\ContentCollectionItemQueryCompiler;

final class ContentCollectionItemRepository implements ContentCollectionItemRepositoryInterface
{
    public function __construct(
        private readonly ContentCollectionFieldRepositoryInterface $fieldRepository,
        private readonly ContentCollectionItemQueryCompiler $compiler,
        private readonly CollectionPublicationQuery $publication = new CollectionPublicationQuery(),
    ) {
    }

    public function findItems(ContentCollectionItemQuery $query): Collection
    {
        $fields = $this->resolveFields($query);
        $builder = $this->baseQuery($query, $fields);
        $this->compiler->applyOrder($builder, $query, $fields);

        if (! $query->includeText) {
            $builder->select(['id', 'collection_id', 'section_id', 'code', 'name', 'active', 'active_from', 'active_to', 'sort', 'view_count', 'created_by', 'updated_by', 'created_at', 'updated_at']);
        }
        $builder->offset($query->offset)->limit($query->limit);
        return $builder->with([
            'values' => static function ($values) use ($query): void {
                $values->orderBy('sort')->orderBy('id');
                if ($query->fields !== null) {
                    $values->whereHas('field', static fn ($field) => $field->whereIn('code', $query->fields));
                }
            },
            'values.field',
        ])->get();
    }

    public function getNameMatches(int $collectionId, string $term, int $limit): Collection
    {
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
        return ContentCollectionItem::query()->where('collection_id', $collectionId)->whereRaw("name LIKE ? ESCAPE '!'", [$like])
            ->orderBy('sort')->orderBy('id')->limit($limit)->get(['id', 'name']);
    }

    public function getAuthors(int $collectionId, int $limit): array
    {
        return ContentCollectionItem::query()->where('collection_id', $collectionId)->whereNotNull('created_by')
            ->groupBy('created_by')->orderByRaw('COUNT(*) DESC')->orderBy('created_by')->limit($limit)
            ->pluck('created_by')->map(intval(...))->all();
    }

    public function getPublishedSectionStats(int $collectionId, DateTimeImmutable $at, ?SectionTree $sections = null): array
    {
        $query = ContentCollectionItem::query();
        $query->where('collection_id', $collectionId)->whereNotNull('section_id');
        $this->publication->apply(builder: $query, collectionId: $collectionId, at: $at, sections: $sections);
        $stats = [];
        $rows = $query->toBase()->groupBy('section_id')->get([
            'section_id',
            new Expression('COUNT(*) AS items'),
            new Expression('MAX(COALESCE(collection_items.active_from, collection_items.created_at)) AS last_published_at'),
        ]);
        foreach ($rows as $row) {
            $stats[(int) $row->section_id] = ['items' => (int) $row->items, 'last_published_at' => (string) $row->last_published_at];
        }
        return $stats;
    }

    public function getNames(array $ids): array
    {
        return $ids === [] ? [] : ContentCollectionItem::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    public function countItems(ContentCollectionItemQuery $query): int
    {
        return $this->baseQuery($query, $this->resolveFields($query))->count();
    }

    public function findById(int $id): ?ContentCollectionItem
    {
        return ContentCollectionItem::query()->find($id);
    }

    public function findForUpdate(int $id): ?ContentCollectionItem
    {
        $query = ContentCollectionItem::query();
        $query->lockForUpdate();
        return $query->find($id);
    }

    public function findByCodeForUpdate(int $collectionId, ?int $sectionId, string $code): ?ContentCollectionItem
    {
        $query = ContentCollectionItem::query()->where('collection_id', $collectionId)
            ->where('section_id', $sectionId)->where('code', $code);
        $query->lockForUpdate();
        return $query->first();
    }

    public function findWithValues(int $id): ?ContentCollectionItem
    {
        return ContentCollectionItem::query()->with(['values' => static fn ($values) => $values->orderBy('sort')->orderBy('id'), 'values.field'])->find($id);
    }

    public function findWithValuesForUpdate(int $id): ?ContentCollectionItem
    {
        $query = ContentCollectionItem::query()->with([
            'values' => static fn ($values) => $values->lockForUpdate()->orderBy('sort')->orderBy('id'),
            'values.field' => static fn ($fields) => $fields->lockForUpdate(),
        ]);
        $query->lockForUpdate();
        return $query->find($id);
    }

    public function incrementViews(int $id, ?int $collectionId = null, ?SectionTree $sections = null): bool
    {
        $collectionId ??= ContentCollectionItem::query()->where('id', $id)->value('collection_id');
        if ($collectionId === null) {
            return false;
        }
        $query = ContentCollectionItem::query()->where('id', $id);
        $this->publication->apply(builder: $query, collectionId: (int) $collectionId, at: new DateTimeImmutable('now', new DateTimeZone('UTC')), sections: $sections);
        return $query->toBase()->update(['view_count' => new Expression('COALESCE(view_count, 0) + 1')]) === 1;
    }

    public function create(array $attributes): ContentCollectionItem
    {
        return ContentCollectionItem::query()->create($attributes);
    }

    public function update(int $id, array $attributes): void
    {
        $item = $this->findForUpdate($id);
        if ($item === null) {
            return;
        }

        $item->fill($attributes)->save();
    }

    public function getForDeletion(int $collectionId, ?array $sectionIds, bool $forUpdate = false): Collection
    {
        $query = ContentCollectionItem::query()->where('collection_id', $collectionId)->orderBy('id');
        if ($sectionIds !== null) {
            $query->whereIn('section_id', $sectionIds);
        }
        if ($forUpdate) {
            $query->lockForUpdate();
        }
        return $query->get(['id', 'section_id', 'code', 'updated_at']);
    }

    public function hasForeignItemsInSectionsForUpdate(int $collectionId, array $sectionIds): bool
    {
        $query = ContentCollectionItem::query()->where('collection_id', '!=', $collectionId)->whereIn('section_id', $sectionIds);
        $query->lockForUpdate();
        return $query->first(['id']) !== null;
    }

    public function delete(int $id): void
    {
        // Values are removed by the FK cascade on collection_item_values.
        ContentCollectionItem::query()->where('id', $id)->delete();
    }

    public function findByCode(int $collectionId, ?int $sectionId, string $code): ?ContentCollectionItem
    {
        $builder = ContentCollectionItem::query()
            ->where('collection_id', $collectionId)
            ->where('code', $code);
        $sectionId === null ? $builder->whereNull('section_id') : $builder->where('section_id', $sectionId);

        return $builder->first();
    }

    public function getVisibleForSitemap(int $collectionId, ?DateTimeImmutable $at = null): iterable
    {
        $query = ContentCollectionItem::query();
        $query->select(['id', 'code', 'section_id', 'updated_at']);
        $this->publication->apply($query, $collectionId, $at ?? new DateTimeImmutable('now', new DateTimeZone('UTC')));
        return $query->orderBy('id')->cursor();
    }

    public function findVisibleByCode(int $collectionId, ?int $sectionId, string $code, ?SectionTree $sections = null): ?ContentCollectionItem
    {
        $query = ContentCollectionItem::query()->with(['values' => static fn ($values) => $values->orderBy('sort')->orderBy('id'), 'values.field'])->where('code', $code)->where('section_id', $sectionId);
        $this->publication->apply(builder: $query, collectionId: $collectionId, at: new DateTimeImmutable('now', new DateTimeZone('UTC')), sections: $sections);
        return $query->first();
    }

    public function findVisibleByIdForUpdate(int $collectionId, int $id): ?ContentCollectionItem
    {
        /** @var Builder<ContentCollectionItem> $query */
        $query = ContentCollectionItem::query()->where('id', $id)->lockForUpdate();
        $this->publication->apply(builder: $query, collectionId: $collectionId, at: new DateTimeImmutable('now', new DateTimeZone('UTC')), current: true);
        return $query->first();
    }

    public function findVisibleById(int $collectionId, int $id, ?SectionTree $sections = null): ?ContentCollectionItem
    {
        $query = ContentCollectionItem::query()->with(['values' => static fn ($values) => $values->orderBy('sort')->orderBy('id'), 'values.field'])->where('id', $id);
        $this->publication->apply(builder: $query, collectionId: $collectionId, at: new DateTimeImmutable('now', new DateTimeZone('UTC')), sections: $sections);
        return $query->first();
    }

    public function isVisible(int $collectionId, int $id, ?SectionTree $sections = null): bool
    {
        $query = ContentCollectionItem::query()->where('id', $id);
        $this->publication->apply(builder: $query, collectionId: $collectionId, at: new DateTimeImmutable('now', new DateTimeZone('UTC')), sections: $sections);
        return $query->exists();
    }

    public function getHiddenIds(int $collectionId, DateTimeImmutable $at, ?SectionTree $sections = null): array
    {
        $visible = ContentCollectionItem::query();
        $this->publication->apply(builder: $visible, collectionId: $collectionId, at: $at, sections: $sections);
        $visible->select('id');

        return array_map(
            'intval',
            ContentCollectionItem::query()
                ->where('collection_id', $collectionId)
                ->whereNotIn('id', $visible->toBase())
                ->pluck('id')
                ->all()
        );
    }

    public function countForPanel(int $collectionId, ItemListFilter $filter, ?array $sectionIds, DateTimeInterface $now): int
    {
        return $this->panelQuery($collectionId, $filter, $sectionIds, $now)->count();
    }

    public function getForPanel(int $collectionId, ItemListFilter $filter, ?array $sectionIds, DateTimeInterface $now, int $limit, int $offset): Collection
    {
        return $this->panelQuery($collectionId, $filter, $sectionIds, $now)
            ->with(['values.field', 'section'])
            ->orderBy($filter->sortBy, $filter->direction)
            ->orderBy('id', $filter->direction)
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    /**
     * @param list<int>|null $sectionIds
     * @return Builder<ContentCollectionItem>
     */
    private function panelQuery(int $collectionId, ItemListFilter $filter, ?array $sectionIds, DateTimeInterface $now): Builder
    {
        $builder = ContentCollectionItem::query()->where('collection_id', $collectionId);

        $search = mb_substr(CollectionTextNormalizer::normalize($filter->search), 0, 255);
        if ($search !== '') {
            $settings = ContentCollection::query()->find($collectionId)->settings ?? [];
            $codes = is_array($settings['search_fields'] ?? null) ? $settings['search_fields'] : [];
            $definitions = $this->fieldRepository->getByCollection($collectionId)->keyBy('code')->all();
            $types = [FieldType::String_, FieldType::Text, FieldType::Html];
            $codes = array_values(array_filter($codes, static fn ($code): bool => is_string($code) && isset($definitions[$code]) && in_array($definitions[$code]->type, $types, true)));
            $textSearch = new CollectionTextSearchDTO($search, $codes);
            $builder->where(function (Builder $query) use ($search, $textSearch): void {
                $query->where(function (Builder $indexed) use ($textSearch): void {
                    $this->compiler->applySearch($indexed, $textSearch);
                })->orWhereRaw("code LIKE ? ESCAPE '!'", ['%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%']);
                if (ctype_digit($search)) {
                    $query->orWhere('id', (int) $search);
                }
            });
        }

        if ($sectionIds !== null) {
            $ids = array_values(array_filter($sectionIds, static fn (int $id): bool => $id !== ItemListFilter::WITHOUT_SECTION));
            $outside = in_array(ItemListFilter::WITHOUT_SECTION, $sectionIds, true);
            $builder->where(static function (Builder $query) use ($ids, $outside): void {
                $query->whereIn('section_id', $ids);
                if ($outside) {
                    $query->orWhereNull('section_id');
                }
            });
        }

        if ($filter->author !== null) {
            $builder->where('created_by', $filter->author);
        }
        if ($filter->minViews !== null && $filter->minViews > 0) {
            $builder->where('view_count', '>=', $filter->minViews);
        }
        if ($filter->createdFrom !== null) {
            $builder->where('created_at', '>=', $filter->createdFrom . ' 00:00:00');
        }
        if ($filter->createdTo !== null) {
            $builder->where('created_at', '<=', $filter->createdTo . ' 23:59:59');
        }

        match ($filter->status) {
            null                  => null,
            ItemStatus::HIDDEN    => $builder->where('active', false),
            ItemStatus::SCHEDULED => $builder->where('active', true)->where('active_from', '>', $now),
            ItemStatus::EXPIRED   => $builder->where('active', true)
                ->where(static fn (Builder $q) => $q->whereNull('active_from')->orWhere('active_from', '<=', $now))
                ->where('active_to', '<', $now),
            ItemStatus::PUBLISHED => $builder->where('active', true)
                ->where(static fn (Builder $q) => $q->whereNull('active_from')->orWhere('active_from', '<=', $now))
                ->where(static fn (Builder $q) => $q->whereNull('active_to')->orWhere('active_to', '>=', $now)),
        };

        return $builder;
    }

    /**
     * Builds the base query: collection, section and the active/publish window,
     * plus the query's filter clauses (base columns and custom EAV fields).
     *
     * @param array<string, CollectionFieldDefinition> $fields
     * @return Builder<ContentCollectionItem>
     */
    private function baseQuery(ContentCollectionItemQuery $query, array $fields): Builder
    {
        $builder = ContentCollectionItem::query()->where('collection_id', $query->collectionId);

        if ($query->withoutSection) {
            $builder->whereNull('section_id');
        } elseif ($query->sectionId !== null) {
            if ($query->includeSubsections) {
                $tree = $query->structure->sections ?? SectionTree::of(ContentCollectionSection::query()->where('collection_id', $query->collectionId)->get());
                $builder->whereIn('section_id', $tree->subtreeOf($query->sectionId));
            } else {
                $builder->where('section_id', $query->sectionId);
            }
        }

        if ($query->onlyActive) {
            $this->publication->apply(builder: $builder, collectionId: $query->collectionId, at: $query->at, sections: $query->structure?->sections);
        }

        $this->compiler->validate($query, $fields);
        $this->compiler->applyFilters($builder, $query, $fields);

        return $builder;
    }

    /**
     * Field definitions used to validate references and selected custom values: those the query
     * brings, read otherwise.
     *
     * @return array<string, CollectionFieldDefinition>
     */
    private function resolveFields(ContentCollectionItemQuery $query): array
    {
        return $query->structure->fields ?? $this->fieldRepository->getByCollection($query->collectionId)
            ->keyBy('code')
            ->map(CollectionFieldDefinition::of(...))
            ->all();
    }
}
