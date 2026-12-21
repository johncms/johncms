<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Infrastructure\Persistence\Repository;

use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Johncms\Database\Query\DailyCounts;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListSort;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;
use Johncms\Modules\Downloads\Domain\Enums\DownloadTopSort;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\Users\User as UserModel;

final class DownloadFileRepository implements DownloadFileRepositoryInterface
{
    private const NEW_FILES_THRESHOLD_SECONDS = 259200; // 3 days

    public function countNewFiles(?string $directoryPrefix = null): int
    {
        return $this->newFilesQuery($directoryPrefix)->count();
    }

    public function countAwaitingModeration(): int
    {
        return $this->awaitingQuery()->count();
    }

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getNewFiles(int $limit, int $offset, ?string $directoryPrefix = null): Collection
    {
        return $this->newFilesQuery($directoryPrefix)
            ->with('category')
            ->orderByDesc('time')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<DownloadFile>
     */
    private function newFilesQuery(?string $directoryPrefix): Builder
    {
        $threshold = time() - self::NEW_FILES_THRESHOLD_SECONDS;

        $query = DownloadFile::query()->where(DownloadFile::PUBLISHED)->where('time', '>', $threshold);

        if ($directoryPrefix !== null) {
            $query->where('dir', 'like', $directoryPrefix . '%');
        }

        return $query;
    }

    public function getTopFiles(DownloadTopSort $sort, int $limit): Collection
    {
        return DownloadFile::query()
            ->with('category')
            ->where(DownloadFile::PUBLISHED)
            ->orderByDesc($sort->column())
            ->limit($limit)
            ->get();
    }

    public function countSearchFiles(string $query, bool $searchInDescription): int
    {
        return $this->searchFilesQuery($query, $searchInDescription)->count();
    }

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getSearchFiles(string $query, bool $searchInDescription, int $limit, int $offset): Collection
    {
        return $this->searchFilesQuery($query, $searchInDescription)
            ->with('category')
            ->orderBy('rus_name')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<DownloadFile>
     */
    private function searchFilesQuery(string $query, bool $searchInDescription): Builder
    {
        $like = '%' . strtr($query, ['_' => '\\_', '%' => '\\%', '*' => '%']) . '%';
        $column = $searchInDescription ? 'about' : 'rus_name';

        return DownloadFile::query()
            ->where(DownloadFile::PUBLISHED)
            ->where($column, 'like', $like);
    }

    public function countTopUsers(): int
    {
        return DownloadFile::query()
            ->where(DownloadFile::PUBLISHED)
            ->where('user_id', '>', 0)
            ->distinct()
            ->count('user_id');
    }

    /**
     * @return SupportCollection<int, UserModel>
     */
    public function getTopUsers(int $limit, int $offset): SupportCollection
    {
        // GROUP BY on download__files.user_id avoids MySQL ONLY_FULL_GROUP_BY issues
        $fileCountsByUserId = DownloadFile::query()
            ->select('user_id')
            ->selectRaw('COUNT(*) AS files_count')
            ->where(DownloadFile::PUBLISHED)
            ->where('user_id', '>', 0)
            ->groupBy('user_id')
            ->orderByDesc('files_count')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->pluck('files_count', 'user_id');

        $userModels = UserModel::query()
            ->whereIn('id', $fileCountsByUserId->keys()->all())
            ->get()
            ->keyBy('id');

        return $fileCountsByUserId->keys()->map(function ($userId) use ($userModels, $fileCountsByUserId) {
            $user = $userModels->get($userId);
            if ($user !== null) {
                $user->files_count = $fileCountsByUserId[$userId];
            }
            return $user;
        })->filter()->values();
    }

    public function countUserFiles(int $userId): int
    {
        return DownloadFile::query()
            ->where(DownloadFile::PUBLISHED)
            ->where('user_id', $userId)
            ->count();
    }

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getUserFiles(int $userId, int $limit, int $offset): Collection
    {
        return DownloadFile::query()
            ->with('category')
            ->where(DownloadFile::PUBLISHED)
            ->where('user_id', $userId)
            ->orderByDesc('time')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function countFavorites(int $userId): int
    {
        return DownloadFile::query()
            ->join('download__bookmark', 'download__files.id', '=', 'download__bookmark.file_id')
            ->where('download__bookmark.user_id', $userId)
            ->where(DownloadFile::PUBLISHED)
            ->count();
    }

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getFavorites(int $userId, int $limit, int $offset): Collection
    {
        return DownloadFile::query()
            ->with('category')
            ->join('download__bookmark', 'download__files.id', '=', 'download__bookmark.file_id')
            ->where('download__bookmark.user_id', $userId)
            ->where(DownloadFile::PUBLISHED)
            ->select('download__files.*', 'download__bookmark.id as bid')
            ->orderByDesc('download__files.time')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function changeCommentCount(int $id, int $delta): void
    {
        $files = DownloadFile::query()->where('id', $id);
        if ($delta >= 0) {
            $files->increment('comm_count', $delta);

            return;
        }

        // Spelled out: the column is unsigned, and SQLite has no GREATEST().
        $files->update(['comm_count' => DownloadFile::query()->getConnection()->raw(
            'CASE WHEN comm_count > ' . -$delta . ' THEN comm_count - ' . -$delta . ' ELSE 0 END'
        )]);
    }

    public function findFile(int $id): ?DownloadFile
    {
        return DownloadFile::query()
            ->whereIn('type', [2, 3])
            ->find($id);
    }

    public function findFileWithCategory(int $id): ?DownloadFile
    {
        return DownloadFile::query()
            ->with('category')
            ->whereIn('type', [2, 3])
            ->find($id);
    }

    public function existsByCategoryAndSlug(int $categoryId, string $slug, ?int $excludeFileId = null): bool
    {
        return DownloadFile::query()
            ->where('refid', $categoryId)
            ->where('slug', $slug)
            ->when($excludeFileId !== null, fn ($q) => $q->where('id', '!=', $excludeFileId))
            ->exists();
    }

    public function findAdditionalFiles(int $fileId): Collection
    {
        /** @var Collection<int, DownloadMoreFile> $files */
        $files = DownloadMoreFile::query()
            ->where('refid', $fileId)
            ->orderBy('time')
            ->get();

        return $files;
    }

    public function countAddedByDay(int $start, int $days): array
    {
        return DailyCounts::count(DownloadFile::query()->where(DownloadFile::PUBLISHED), 'time', $start, $days);
    }

    public function getUnpublishedIds(): array
    {
        return array_map('intval', DownloadFile::query()->where('type', 3)->orWhere('active', 0)->pluck('id')->all());
    }

    public function getAwaitingModeration(int $limit, int $offset): Collection
    {
        return $this->awaitingQuery()->orderByDesc('time')->offset($offset)->limit($limit)->get();
    }

    public function publishFile(int $id): bool
    {
        // One conditional update, so a file two moderators publish at once is published once.
        return DownloadFile::query()
            ->where('id', $id)
            ->where(static function (Builder $unpublished): void {
                $unpublished->where('type', 3)->orWhere('active', 0);
            })
            ->update(['type' => 2, 'active' => 1]) > 0;
    }

    public function hideFile(int $id): bool
    {
        return DownloadFile::query()->where('id', $id)->where('active', 1)->update(['type' => 2, 'active' => 0]) > 0;
    }

    public function approveAllAwaitingFiles(): void
    {
        $this->awaitingQuery()->update(['type' => 2]);
    }

    public function findManyForPanel(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection();
        }

        /** @var Collection<int, DownloadFile> $files */
        $files = DownloadFile::query()
            ->with('category')
            ->whereIn('id', $ids)
            ->whereIn('type', [2, 3])
            ->orderBy('rus_name')
            ->get();

        return $files;
    }

    public function countForPanel(string $search, ?string $directory, DownloadFileListStatus $status, int $authorId): int
    {
        return $this->panelQuery($search, $directory, $status, $authorId)->count();
    }

    public function getForPanel(
        string $search,
        ?string $directory,
        DownloadFileListStatus $status,
        int $authorId,
        DownloadFileListSort $sort,
        SortDirection $direction,
        int $limit,
        int $offset,
    ): Collection {
        $column = match ($sort) {
            DownloadFileListSort::DATE      => 'time',
            DownloadFileListSort::TITLE     => 'rus_name',
            DownloadFileListSort::DOWNLOADS => 'field',
        };

        /** @var Collection<int, DownloadFile> $files */
        $files = $this->panelQuery($search, $directory, $status, $authorId)
            ->with('category')
            ->orderBy($column, $direction->value)
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get();

        return $files;
    }

    /**
     * The queue of the moderators.
     *
     * @return Builder<DownloadFile>
     */
    private function awaitingQuery(): Builder
    {
        return DownloadFile::query()->where('type', 3)->where('active', 1);
    }

    /**
     * @return Builder<DownloadFile>
     */
    private function panelQuery(string $search, ?string $directory, DownloadFileListStatus $status, int $authorId): Builder
    {
        $query = DownloadFile::query();
        match ($status) {
            DownloadFileListStatus::ANY       => $query->whereIn('type', [2, 3]),
            DownloadFileListStatus::PUBLISHED => $query->where(DownloadFile::PUBLISHED),
            DownloadFileListStatus::AWAITING  => $query->where('type', 3)->where('active', 1),
            DownloadFileListStatus::HIDDEN    => $query->where('active', 0),
        };

        if ($authorId > 0) {
            $query->where('user_id', $authorId);
        }

        if ($directory !== null) {
            // The folder itself and the folders inside it, not a neighbour whose name begins the same.
            $query->where(static function (Builder $inside) use ($directory): void {
                $inside->where('dir', $directory)
                    ->orWhere('dir', 'like', strtr($directory, ['\\' => '\\\\', '_' => '\\_', '%' => '\\%']) . '/%');
            });
        }

        if ($search !== '') {
            $like = '%' . strtr($search, ['\\' => '\\\\', '_' => '\\_', '%' => '\\%']) . '%';
            $query->where(static function (Builder $found) use ($search, $like): void {
                $found->where('rus_name', 'like', $like)->orWhere('name', 'like', $like);
                if (ctype_digit($search)) {
                    $found->orWhere('id', (int) $search);
                }
            });
        }

        return $query;
    }
}
