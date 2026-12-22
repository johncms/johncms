<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Database\Query\DailyCounts;
use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Johncms\Modules\Library\Domain\Enums\ArticleListSort;
use Johncms\Modules\Library\Domain\Enums\ArticleListStatus;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

class LibraryTextRepository implements LibraryTextRepositoryInterface
{
    public function getTopByField(string $field, int $limit): Collection
    {
        return LibraryText::query()
            ->where(LibraryText::PUBLISHED)
            ->where($field, '>', 0)
            ->orderByDesc($field)
            ->limit($limit)
            ->get();
    }

    public function getTopByRating(int $limit): Collection
    {
        $subquery = Capsule::table('cms_library_rating')
            ->selectRaw('`st_id`, COUNT(*) AS `cnt`, AVG(`point`) AS `avg`')
            ->groupBy('st_id');

        return LibraryText::query()
            ->joinSub($subquery, 'r', 'r.st_id', '=', 'library_texts.id')
            ->where(LibraryText::PUBLISHED)
            ->select('library_texts.*')
            ->orderByDesc('r.avg')
            ->orderByDesc('r.cnt')
            ->limit($limit)
            ->get();
    }

    public function countPublishedByAuthor(int $userId): int
    {
        return $this->reachableQuery()->where('uploader_id', $userId)->count();
    }

    public function getPublishedByAuthor(int $userId, int $limit): Collection
    {
        return $this->reachableQuery()
            ->where('uploader_id', $userId)
            ->select(['id', 'cat_id', 'slug', 'name', 'time', 'announce'])
            ->selectRaw('SUBSTR(text, 1, 2000) AS beginning')
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The published articles that have an address: one left without its section has none.
     *
     * @return Builder<LibraryText>
     */
    private function reachableQuery(): Builder
    {
        $articles = LibraryText::query()->where(LibraryText::PUBLISHED);
        $articles->whereIn('cat_id', LibraryCategory::query()->select('id'));

        return $articles;
    }

    public function countNew(): int
    {
        return LibraryText::query()
            ->where('time', '>', time() - 259200)
            ->where(LibraryText::PUBLISHED)
            ->count();
    }

    public function countAwaitingModeration(): int
    {
        return $this->awaitingQuery()->count();
    }

    public function getNew(int $page, int $perPage): Collection
    {
        return LibraryText::query()
            ->where('time', '>', time() - 259200)
            ->where(LibraryText::PUBLISHED)
            ->orderByDesc('time')
            ->forPage($page, $perPage)
            ->get();
    }

    public function searchCount(string $query, bool $inTitle): int
    {
        $field = $inTitle ? 'name' : 'text';
        return LibraryText::query()
            ->where(LibraryText::PUBLISHED)
            ->whereRaw('MATCH (`' . $field . '`) AGAINST (? IN BOOLEAN MODE)', [$query])
            ->count();
    }

    public function search(string $query, bool $inTitle, int $page, int $perPage): Collection
    {
        $field = $inTitle ? 'name' : 'text';
        return LibraryText::query()
            ->selectRaw('*, MATCH (`' . $field . '`) AGAINST (? IN BOOLEAN MODE) AS `rel`', [$query])
            ->where(LibraryText::PUBLISHED)
            ->whereRaw('MATCH (`' . $field . '`) AGAINST (? IN BOOLEAN MODE)', [$query])
            ->orderByDesc('rel')
            ->forPage($page, $perPage)
            ->get();
    }

    public function countAddedByDay(int $start, int $days): array
    {
        return DailyCounts::count(LibraryText::query()->where(LibraryText::PUBLISHED), 'time', $start, $days);
    }

    public function findById(int $id): ?LibraryText
    {
        return LibraryText::query()->find($id);
    }

    public function countForPanel(string $search, ?array $sectionIds, ArticleListStatus $status): int
    {
        return $this->panelQuery($search, $sectionIds, $status)->count();
    }

    public function getForPanel(
        string $search,
        ?array $sectionIds,
        ArticleListStatus $status,
        ArticleListSort $sort,
        SortDirection $direction,
        int $limit,
        int $offset,
    ): Collection {
        $column = match ($sort) {
            ArticleListSort::DATE     => 'time',
            ArticleListSort::TITLE    => 'name',
            ArticleListSort::READINGS => 'count_views',
        };

        return $this->panelQuery($search, $sectionIds, $status)
            ->select(['id', 'cat_id', 'slug', 'name', 'time', 'uploader', 'uploader_id', 'count_views', 'premod', 'active'])
            ->orderBy($column, $direction->value)
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function findManyForPanel(array $ids): Collection
    {
        return LibraryText::query()
            ->select(['id', 'cat_id', 'name', 'premod', 'active'])
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function create(array $fields): LibraryText
    {
        return LibraryText::query()->create($fields);
    }

    public function update(LibraryText $article, array $fields): void
    {
        $article->update($fields);
    }

    public function setPublished(int $id, bool $published): void
    {
        $this->setPublishedMany([$id], $published);
    }

    public function setPublishedMany(array $ids, bool $published): void
    {
        LibraryText::query()->whereIn('id', $ids)->update(['premod' => 1, 'active' => $published ? 1 : 0]);
    }

    public function moveMany(array $ids, int $sectionId): void
    {
        LibraryText::query()->whereIn('id', $ids)->update(['cat_id' => $sectionId]);
    }

    public function publishAllAwaiting(): void
    {
        $this->awaitingQuery()->update(['premod' => 1]);
    }

    public function deleteMany(array $ids): void
    {
        Capsule::table('library_tags')->whereIn('lib_text_id', $ids)->delete();
        Capsule::table('cms_library_rating')->whereIn('st_id', $ids)->delete();
        LibraryText::query()->whereIn('id', $ids)->delete();
    }

    public function changeCommentCount(int $id, int $delta): void
    {
        $texts = LibraryText::query()->where('id', $id);
        if ($delta >= 0) {
            $texts->increment('comm_count', $delta);

            return;
        }

        // Spelled out: the column is unsigned, and SQLite has no GREATEST().
        $texts->update(['comm_count' => Capsule::connection()->raw(
            'CASE WHEN comm_count > ' . -$delta . ' THEN comm_count - ' . -$delta . ' ELSE 0 END'
        )]);
    }

    public function getUnpublishedIds(): array
    {
        return array_map('intval', LibraryText::query()->where('premod', 0)->orWhere('active', 0)->pluck('id')->all());
    }

    public function ratings(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $ratings = [];
        $rows = Capsule::table('cms_library_rating')
            ->selectRaw('`st_id`, AVG(`point`) AS `rate`, COUNT(*) AS `votes`')
            ->whereIn('st_id', $ids)
            ->groupBy('st_id')
            ->get();
        foreach ($rows as $row) {
            $ratings[(int) $row->st_id] = ['rate' => floor((float) $row->rate * 2) / 2, 'votes' => (int) $row->votes];
        }

        return $ratings;
    }

    /**
     * The queue of the moderators; an article they have hidden is not in it.
     *
     * @return Builder<LibraryText>
     */
    private function awaitingQuery(): Builder
    {
        return LibraryText::query()->where('premod', 0)->where('active', 1);
    }

    /**
     * @param list<int>|null $sectionIds
     * @return Builder<LibraryText>
     */
    private function panelQuery(string $search, ?array $sectionIds, ArticleListStatus $status): Builder
    {
        $query = match ($status) {
            ArticleListStatus::ANY       => LibraryText::query(),
            ArticleListStatus::PUBLISHED => LibraryText::query()->where(LibraryText::PUBLISHED),
            ArticleListStatus::AWAITING  => $this->awaitingQuery(),
            ArticleListStatus::HIDDEN    => LibraryText::query()->where('active', 0),
        };

        if ($sectionIds !== null) {
            $query->whereIn('cat_id', $sectionIds);
        }

        if ($search !== '') {
            $like = '%' . strtr($search, ['\\' => '\\\\', '_' => '\\_', '%' => '\\%']) . '%';
            $query->where(static function (Builder $found) use ($search, $like): void {
                $found->where('name', 'like', $like);
                if (ctype_digit($search)) {
                    $found->orWhere('id', (int) $search);
                }
            });
        }

        return $query;
    }
}
