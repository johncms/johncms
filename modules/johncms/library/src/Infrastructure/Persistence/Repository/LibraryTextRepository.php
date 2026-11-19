<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Database\Query\DailyCounts;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

class LibraryTextRepository implements LibraryTextRepositoryInterface
{
    public function countTopByField(string $field): int
    {
        return LibraryText::query()->where('premod', 1)->where($field, '>', 0)->count();
    }

    public function countTopByRating(): int
    {
        return (int) Capsule::table('cms_library_rating')
            ->join('library_texts', 'library_texts.id', '=', 'cms_library_rating.st_id')
            ->where('library_texts.premod', 1)
            ->distinct()
            ->count('cms_library_rating.st_id');
    }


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
}
