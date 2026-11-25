<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Domain\Repository;

interface AlbumVoteRepositoryInterface
{
    /**
     * Whether the user has already voted for the given photo.
     */
    public function hasUserVote(int $userId, int $fileId): bool;

    /**
     * Store a user's vote for a photo. Returns false when the vote already exists.
     */
    public function addVote(int $userId, int $fileId, int $vote): bool;

    /**
     * Delete every vote attached to the given photos.
     *
     * @param list<int> $photoIds
     */
    public function deleteByPhotoIds(array $photoIds): void;
}
