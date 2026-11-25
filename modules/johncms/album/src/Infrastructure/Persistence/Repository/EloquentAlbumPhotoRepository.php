<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Johncms\Database\Query\DailyCounts;
use Johncms\Modules\Album\Application\Comments\AlbumCommentSubject;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Enums\TopFilter;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;

final class EloquentAlbumPhotoRepository implements AlbumPhotoRepositoryInterface
{
    private const RECENT_COMMENTS_PERIOD = 86400; // 24 hours

    public function countNewPublicSince(int $time): int
    {
        return $this->publicPhotos()->where('time', '>', $time)->count();
    }

    public function findById(int $photoId): ?AlbumPhoto
    {
        return AlbumPhoto::query()->with(['album', 'user'])->find($photoId);
    }

    public function countByAlbum(int $albumId): int
    {
        return AlbumPhoto::query()->where('album_id', $albumId)->count();
    }

    public function create(
        int $albumId,
        int $userId,
        string $imgName,
        string $tmbName,
        string $description,
        int $time,
        int $access
    ): AlbumPhoto {
        $photo = new AlbumPhoto();
        $photo->album_id = $albumId;
        $photo->user_id = $userId;
        $photo->img_name = $imgName;
        $photo->tmb_name = $tmbName;
        $photo->description = $description;
        $photo->time = $time;
        $photo->access = $access;
        $photo->save();

        return $photo;
    }

    public function lockByAlbum(int $albumId): Collection
    {
        $query = AlbumPhoto::query();
        $query->where('album_id', $albumId)->orderBy('id')->lockForUpdate();

        return $query->get();
    }

    public function deleteByIds(array $photoIds): void
    {
        AlbumPhoto::query()->whereIn('id', $photoIds)->delete();
    }

    public function deleteInteractions(array $photoIds): void
    {
        Capsule::table('cms_album_downloads')->whereIn('file_id', $photoIds)->delete();
        Capsule::table('cms_album_views')->whereIn('file_id', $photoIds)->delete();
    }

    public function fileIsReferenced(int $ownerId, string $name): bool
    {
        return AlbumPhoto::query()
            ->where('user_id', $ownerId)
            ->where(static function (Builder $photo) use ($name): void {
                $photo->where('img_name', $name)->orWhere('tmb_name', $name);
            })
            ->exists();
    }

    public function lockById(int $photoId): ?AlbumPhoto
    {
        $query = AlbumPhoto::query();
        $query->whereKey($photoId)->lockForUpdate();

        return $query->first();
    }

    public function countPhotosAfter(int $albumId, int $photoId): int
    {
        return AlbumPhoto::query()
            ->where('album_id', $albumId)
            ->where('id', '>', $photoId)
            ->count();
    }

    /**
     * @return Collection<int, AlbumPhoto>
     */
    public function getPhotosByAlbum(int $albumId, int $limit, int $offset): Collection
    {
        return AlbumPhoto::query()
            ->with(['album', 'user'])
            ->where('album_id', $albumId)
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function getPhotoByAlbumOffset(int $albumId, int $offset): ?AlbumPhoto
    {
        return AlbumPhoto::query()
            ->with(['album', 'user'])
            ->where('album_id', $albumId)
            ->orderByDesc('id')
            ->offset(max(0, $offset))
            ->limit(1)
            ->first();
    }

    public function hasUserView(int $userId, int $photoId): bool
    {
        return Capsule::table('cms_album_views')
            ->where('user_id', $userId)
            ->where('file_id', $photoId)
            ->exists();
    }

    public function addView(int $userId, int $photoId, int $time): void
    {
        Capsule::table('cms_album_views')->insert([
            'user_id' => $userId,
            'file_id' => $photoId,
            'time'    => $time,
        ]);
    }

    public function refreshViewsCount(int $photoId): void
    {
        $views = Capsule::table('cms_album_views')->where('file_id', $photoId)->count();
        AlbumPhoto::query()->where('id', $photoId)->update(['views' => $views]);
    }

    public function hasUserDownload(int $userId, int $photoId): bool
    {
        return Capsule::table('cms_album_downloads')
            ->where('user_id', $userId)
            ->where('file_id', $photoId)
            ->exists();
    }

    public function addDownload(int $userId, int $photoId, int $time): void
    {
        Capsule::table('cms_album_downloads')->insert([
            'user_id' => $userId,
            'file_id' => $photoId,
            'time'    => $time,
        ]);
    }

    public function refreshDownloadsCount(int $photoId): void
    {
        $downloads = Capsule::table('cms_album_downloads')->where('file_id', $photoId)->count();
        AlbumPhoto::query()->where('id', $photoId)->update(['downloads' => $downloads]);
    }

    public function incrementVotePlus(int $photoId): void
    {
        AlbumPhoto::query()->where('id', $photoId)->increment('vote_plus');
    }

    public function incrementVoteMinus(int $photoId): void
    {
        AlbumPhoto::query()->where('id', $photoId)->increment('vote_minus');
    }

    public function updateDescription(int $photoId, string $description): void
    {
        AlbumPhoto::query()->where('id', $photoId)->update(['description' => $description]);
    }

    public function moveToAlbum(int $photoId, int $albumId, int $access): void
    {
        AlbumPhoto::query()->where('id', $photoId)->update([
            'album_id' => $albumId,
            'access'   => $access,
        ]);
    }

    public function setUnreadComments(int $photoId, bool $unread): void
    {
        AlbumPhoto::query()->where('id', $photoId)->update(['unread_comments' => $unread]);
    }

    public function changeCommentCount(int $photoId, int $delta): void
    {
        $photos = AlbumPhoto::query()->where('id', $photoId);
        if ($delta >= 0) {
            $photos->increment('comm_count', $delta);

            return;
        }

        // Spelled out: the column is unsigned, and SQLite has no GREATEST().
        $photos->update(['comm_count' => Capsule::connection()->raw(
            'CASE WHEN comm_count > ' . -$delta . ' THEN comm_count - ' . -$delta . ' ELSE 0 END'
        )]);
    }

    public function countWithUnreadComments(int $userId): int
    {
        return AlbumPhoto::query()->where('user_id', $userId)->where('unread_comments', 1)->count();
    }

    public function setAccessForAlbum(int $albumId, int $access): void
    {
        AlbumPhoto::query()->where('album_id', $albumId)->update(['access' => $access]);
    }

    public function countTop(
        TopFilter $filter,
        ?int $restrictToPublicForUser,
        int $currentUserId
    ): int {
        return $this->topQuery($filter, $restrictToPublicForUser, $currentUserId)->reorder()->count();
    }

    /**
     * @return Collection<int, AlbumPhoto>
     */
    public function getTop(
        TopFilter $filter,
        ?int $restrictToPublicForUser,
        int $currentUserId,
        int $limit,
        int $offset
    ): Collection {
        return $this->topQuery($filter, $restrictToPublicForUser, $currentUserId)
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<AlbumPhoto>
     */
    private function topQuery(
        TopFilter $filter,
        ?int $restrictToPublicForUser,
        int $currentUserId
    ): Builder {
        $query = $filter === TopFilter::New ? $this->publicPhotos() : AlbumPhoto::query();
        $query->with(['album', 'user'])
            ->select('cms_album_files.*');

        $this->applyTopFilter($query, $filter, $currentUserId);
        $query->orderByDesc('cms_album_files.id');

        if ($filter === TopFilter::New) {
            return $query;
        }

        if (! $filter->isOwnerScoped() && $restrictToPublicForUser !== null) {
            $query->whereHas(
                'album',
                static fn (Builder $album): Builder => $album
                    ->where('access', AlbumAccess::Public->value)
                    ->orWhere('user_id', $restrictToPublicForUser)
            );
        } else {
            $query->has('album');
        }

        return $query;
    }

    private function applyTopFilter(Builder $query, TopFilter $filter, int $currentUserId): void
    {
        match ($filter) {
            TopFilter::New => $query->orderByDesc('cms_album_files.time'),
            TopFilter::Views => $query
                ->where('cms_album_files.views', '>', 0)
                ->orderByDesc('cms_album_files.views')
                ->orderByDesc('cms_album_files.downloads'),
            TopFilter::Downloads => $query
                ->where('cms_album_files.downloads', '>', 0)
                ->orderByDesc('cms_album_files.downloads')
                ->orderByDesc('cms_album_files.views'),
            TopFilter::Comments => $query
                ->where('cms_album_files.comm_count', '>', 0)
                ->orderByDesc('cms_album_files.comm_count')
                ->orderByDesc('cms_album_files.views'),
            TopFilter::Votes => $query
                ->whereRaw('(vote_plus - vote_minus) > 2')
                ->orderByRaw('(vote_plus - vote_minus) DESC')
                ->orderByDesc('cms_album_files.views'),
            TopFilter::Worst => $query
                ->whereRaw('(vote_plus - vote_minus) < -2')
                ->orderByRaw('(vote_plus - vote_minus) ASC')
                ->orderBy('cms_album_files.views'),
            TopFilter::RecentComments => $this->applyRecentCommentsFilter($query),
            TopFilter::MyComments => $this->applyMyCommentsFilter($query, $currentUserId),
        };
    }

    private function applyRecentCommentsFilter(Builder $query): void
    {
        $since = gmdate('Y-m-d H:i:s', time() - self::RECENT_COMMENTS_PERIOD);

        // The comments of the photos are the comments of the core, kept in UTC.
        $latestComments = Capsule::table('comments')
            ->select('subject_id')
            ->selectRaw('MAX(created_at) AS mtime')
            ->where('subject_type', AlbumCommentSubject::TYPE)
            ->where('created_at', '>', $since)
            ->groupBy('subject_id');

        $query
            ->joinSub($latestComments, 'comm2', static function (JoinClause $join): void {
                $join->on('cms_album_files.id', '=', 'comm2.subject_id');
            })
            ->orderByDesc('comm2.mtime');
    }

    private function applyMyCommentsFilter(Builder $query, int $currentUserId): void
    {
        $query
            ->where('cms_album_files.user_id', $currentUserId)
            ->where('cms_album_files.unread_comments', 1)
            ->orderByDesc(
                Capsule::table('comments')
                    ->selectRaw('MAX(created_at)')
                    ->where('subject_type', AlbumCommentSubject::TYPE)
                    ->whereColumn('comments.subject_id', 'cms_album_files.id')
            );
    }

    public function countByUsers(array $userIds, ?int $restrictToVisibleForUser): array
    {
        if ($userIds === []) {
            return [];
        }

        $query = AlbumPhoto::query();
        $query->select('user_id')
            ->selectRaw('COUNT(*) AS aggregate')
            ->whereIn('user_id', $userIds);

        if ($restrictToVisibleForUser !== null) {
            $query->whereHas(
                'album',
                static function (Builder $album) use ($restrictToVisibleForUser): void {
                    $album->whereIn('access', [AlbumAccess::Password->value, AlbumAccess::Public->value])
                        ->orWhere('user_id', $restrictToVisibleForUser);
                }
            );
        } else {
            $query->has('album');
        }

        return $query->groupBy('user_id')->pluck('aggregate', 'user_id')->all();
    }

    public function countPublicByOwner(int $ownerId): int
    {
        return $this->publicByOwner($ownerId)->count();
    }

    public function getPublicByOwner(int $ownerId, int $limit): Collection
    {
        $query = $this->publicByOwner($ownerId);
        $query->orderByDesc('time')->orderByDesc('id')->limit($limit);

        return $query->get();
    }

    /** @return Builder<AlbumPhoto> */
    private function publicByOwner(int $ownerId): Builder
    {
        return $this->publicPhotos()->where('user_id', $ownerId);
    }

    /** @return Builder<AlbumPhoto> */
    private function publicPhotos(): Builder
    {
        return AlbumPhoto::query()
            ->whereHas('album', static fn (Builder $album): Builder => $album->where('access', AlbumAccess::Public->value));
    }

    public function countAddedByDay(int $start, int $days): array
    {
        return DailyCounts::count(AlbumPhoto::query(), 'time', $start, $days);
    }

    public function getIdsClosedTo(int $viewerId): array
    {
        return array_map('intval', AlbumPhoto::query()
            ->whereDoesntHave(
                'album',
                static fn (Builder $album): Builder => $album
                    ->where('access', AlbumAccess::Public->value)
                    ->orWhere('user_id', $viewerId)
            )
            ->pluck('id')
            ->all());
    }
}
