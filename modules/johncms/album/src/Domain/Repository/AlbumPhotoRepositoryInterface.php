<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Album\Domain\Enums\TopFilter;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;

interface AlbumPhotoRepositoryInterface
{
    /**
     * Count public photos uploaded after the given timestamp.
     */
    public function countNewPublicSince(int $time): int;

    /**
     * Find a photo by id, eager-loading its album and user, or null when missing.
     */
    public function findById(int $photoId): ?AlbumPhoto;

    /**
     * Count the photos belonging to an album.
     */
    public function countByAlbum(int $albumId): int;

    /**
     * Insert a new photo into an album and return the created model.
     */
    public function create(
        int $albumId,
        int $userId,
        string $imgName,
        string $tmbName,
        string $description,
        int $time,
        ?string $disk = null,
        ?int $width = null,
        ?int $height = null,
    ): AlbumPhoto;

    /**
     * Lock the photos of an album during deletion.
     *
     * @return Collection<int, AlbumPhoto>
     */
    public function lockByAlbum(int $albumId): Collection;

    /** @param list<int> $photoIds */
    public function deleteByIds(array $photoIds): void;

    /** @param list<int> $photoIds */
    public function deleteInteractions(array $photoIds): void;

    public function fileIsReferenced(int $ownerId, string $name, ?string $disk = null): bool;

    /** @return iterable<AlbumPhoto> */
    public function legacyPhotos(bool $alreadyMoved): iterable;

    public function countLegacyPhotos(bool $alreadyMoved): int;

    public function markMigrated(AlbumPhoto $photo, string $name, string $marker, ?int $width, ?int $height): bool;

    public function clearMigrationMarker(AlbumPhoto $photo): void;

    public function lockById(int $photoId): ?AlbumPhoto;

    /**
     * Count the photos of an album positioned before the given one
     * (i.e. with a greater id, since albums are ordered by id descending).
     */
    public function countPhotosAfter(int $albumId, int $photoId): int;

    /**
     * Get a page of an album's photos (newest first), eager-loading album and user.
     *
     * @return Collection<int, AlbumPhoto>
     */
    public function getPhotosByAlbum(int $albumId, int $limit, int $offset): Collection;

    /**
     * @param list<int> $albumIds
     * @return array<int, list<int>> Album ID to the IDs of its latest photos, the newest first.
     */
    public function latestIdsByAlbums(array $albumIds, int $perAlbum): array;

    /** @return array{previous: ?int, next: ?int} */
    public function neighbors(int $albumId, int $photoId): array;

    public function recordView(int $userId, int $photoId, int $time): void;

    public function recordDownload(int $userId, int $photoId, int $time): void;

    /**
     * Increment the cached positive votes counter of the photo.
     */
    public function incrementVotePlus(int $photoId): void;

    /**
     * Increment the cached negative votes counter of the photo.
     */
    public function incrementVoteMinus(int $photoId): void;

    /**
     * Update the description of the photo.
     */
    public function updateDescription(int $photoId, string $description): void;

    /**
     * Move the photo to another album.
     */
    public function moveToAlbum(int $photoId, int $albumId): void;

    /**
     * Set the "unread comments" flag of the photo.
     */
    public function setUnreadComments(int $photoId, bool $unread): void;

    /** Change the number of comments of the photo by the delta, never below zero, in one statement. */
    public function changeCommentCount(int $photoId, int $delta): void;

    /**
     * The photos of a user that have comments their owner has not read.
     */
    public function countWithUnreadComments(int $userId): int;

    /**
     * Count photos for one of the "top" feeds (mirrors {@see getTop()} filters).
     */
    public function countTop(
        TopFilter $filter,
        ?int $restrictToPublicForUser,
        int $currentUserId
    ): int;

    /**
     * Get a page of photos for one of the "top" feeds, eager-loading album and user.
     *
     * For non owner-scoped feeds, when $restrictToPublicForUser is provided only
     * public photos or photos owned by that user are returned (pass null to
     * bypass, e.g. for moderators). Owner-scoped feeds use $currentUserId.
     *
     * @return Collection<int, AlbumPhoto>
     */
    public function getTop(
        TopFilter $filter,
        ?int $restrictToPublicForUser,
        int $currentUserId,
        int $limit,
        int $offset
    ): Collection;

    /**
     * Count visible photos grouped by owner for the given user ids.
     *
     * Returns a map of user id => photo count. When $restrictToVisibleForUser is
     * provided, only photos visible to that user (non-private) or owned by them
     * are counted. Pass null to bypass the visibility restriction.
     *
     * @param list<int> $userIds
     * @return array<int, int>
     */
    public function countByUsers(array $userIds, ?int $restrictToVisibleForUser): array;

    public function countPublicByOwner(int $ownerId): int;

    /** @return Collection<int, AlbumPhoto> */
    public function getPublicByOwner(int $ownerId, int $limit): Collection;

    /**
     * The latest photos of open albums for each owner, in one query: the same for every viewer.
     *
     * @param list<int> $ownerIds
     * @return array<int, list<int>> Owner ID to photo IDs, the newest first.
     */
    public function latestPublicIdsByOwners(array $ownerIds, int $perOwner): array;

    /**
     * The photos uploaded on each of the days starting at the given second.
     *
     * @return list<int> One number per day, oldest first.
     */
    public function countAddedByDay(int $start, int $days): array;

    /**
     * The photos of the private and the password-protected albums of everybody but the viewer.
     *
     * @return list<int>
     */
    public function getIdsClosedTo(int $viewerId): array;
}
