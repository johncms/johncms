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
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

class LibraryTextRepository implements LibraryTextRepositoryInterface
{
    public function getTopByField(string $field, int $limit): Collection
    {
        return LibraryText::query()
            ->where('premod', 1)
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
            ->where('library_texts.premod', 1)
            ->select('library_texts.*')
            ->orderByDesc('r.avg')
            ->orderByDesc('r.cnt')
            ->limit($limit)
            ->get();
    }

    public function countNew(): int
    {
        return LibraryText::query()
            ->where('time', '>', time() - 259200)
            ->where('premod', 1)
            ->count();
    }

    public function countAwaitingModeration(): int
    {
        return LibraryText::query()->where('premod', 0)->count();
    }

    public function getNew(int $page, int $perPage): Collection
    {
        return LibraryText::query()
            ->where('time', '>', time() - 259200)
            ->where('premod', 1)
            ->orderByDesc('time')
            ->forPage($page, $perPage)
            ->get();
    }

    public function searchCount(string $query, bool $inTitle): int
    {
        $field = $inTitle ? 'name' : 'text';
        return LibraryText::query()
            ->where('premod', 1)
            ->whereRaw('MATCH (`' . $field . '`) AGAINST (? IN BOOLEAN MODE)', [$query])
            ->count();
    }

    public function search(string $query, bool $inTitle, int $page, int $perPage): Collection
    {
        $field = $inTitle ? 'name' : 'text';
        return LibraryText::query()
            ->selectRaw('*, MATCH (`' . $field . '`) AGAINST (? IN BOOLEAN MODE) AS `rel`', [$query])
            ->where('premod', 1)
            ->whereRaw('MATCH (`' . $field . '`) AGAINST (? IN BOOLEAN MODE)', [$query])
            ->orderByDesc('rel')
            ->forPage($page, $perPage)
            ->get();
    }

    public function countAddedByDay(int $start, int $days): array
    {
        return DailyCounts::count(LibraryText::query()->where('premod', 1), 'time', $start, $days);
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
            ->select(['id', 'cat_id', 'slug', 'name', 'time', 'uploader', 'uploader_id', 'count_views', 'premod'])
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
            ->select(['id', 'cat_id', 'name', 'premod'])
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
        LibraryText::query()->whereKey($id)->update(['premod' => $published ? 1 : 0]);
    }

    public function setPublishedMany(array $ids, bool $published): void
    {
        LibraryText::query()->whereIn('id', $ids)->update(['premod' => $published ? 1 : 0]);
    }

    public function moveMany(array $ids, int $sectionId): void
    {
        LibraryText::query()->whereIn('id', $ids)->update(['cat_id' => $sectionId]);
    }

    public function publishAllAwaiting(): void
    {
        LibraryText::query()->where('premod', 0)->update(['premod' => 1]);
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
        return array_map('intval', LibraryText::query()->where('premod', 0)->pluck('id')->all());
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
     * @param list<int>|null $sectionIds
     * @return Builder<LibraryText>
     */
    private function panelQuery(string $search, ?array $sectionIds, ArticleListStatus $status): Builder
    {
        $query = LibraryText::query();

        if ($status !== ArticleListStatus::ANY) {
            $query->where('premod', $status === ArticleListStatus::PUBLISHED ? 1 : 0);
        }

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
