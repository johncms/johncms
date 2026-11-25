<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Users\Gender;
use Johncms\Users\User;

interface AlbumRepositoryInterface
{
    /**
     * Find a user by id, or null when it does not exist.
     */
    public function findUserById(int $userId): ?User;

    /** Lock the owner row during the check and creation of a new album. */
    public function lockOwner(int $ownerId): bool;

    public function countByOwner(int $ownerId): int;

    public function countPublic(): int;

    /**
     * Find an album by id, or null when it does not exist.
     */
    public function findById(int $albumId): ?Album;

    /**
     * Get the albums owned by a user except the given one, ordered by sort
     * (used as the target list when moving a photo to another album).
     *
     * @return Collection<int, Album>
     */
    public function getUserAlbumsExcept(int $userId, int $excludeAlbumId): Collection;

    /**
     * Get the albums owned by a user, ordered by sort.
     *
     * Each album carries a dynamic `photos_count` attribute with the total
     * number of its photos. When $restrictToVisibleForUser is provided, private
     * albums are hidden unless owned by that user (pass null to bypass, e.g. for
     * moderators).
     *
     * @return Collection<int, Album>
     */
    public function getUserAlbums(int $userId, ?int $restrictToVisibleForUser): Collection;

    /**
     * Count album owners, optionally filtered by gender.
     *
     * Mirrors the filters of {@see getOwners()}. Pass $gender = null to include
     * owners regardless of gender and $restrictToVisibleForUser = null to
     * bypass the visibility restriction.
     */
    public function countOwners(?Gender $gender, ?int $restrictToVisibleForUser): int;

    /**
     * Get a page of album owners, optionally filtered by gender, ordered by user name and ID.
     *
     * Each returned user model has a dynamic `count_albums` attribute holding the
     * number of their visible albums. Pass $gender = null to include owners
     * regardless of gender and $restrictToVisibleForUser = null to bypass the visibility
     * restriction.
     *
     * @return Collection<int, User>
     */
    public function getOwners(?Gender $gender, ?int $restrictToVisibleForUser, int $limit, int $offset): Collection;

    /**
     * Whether the user already owns an album with the given name.
     */
    public function existsByNameForUser(int $userId, string $name): bool;

    /**
     * Create a new album for the user, appending it to the end of their sort order.
     */
    public function create(int $userId, string $name, string $description, ?string $password, int $access): Album;

    /**
     * Update the album's editable fields.
     */
    public function update(Album $album, string $name, string $description, ?string $password, int $access): void;

    /**
     * Delete the album row.
     */
    public function delete(Album $album): void;

    /**
     * Find the user's album positioned directly above the given sort value
     * (the greatest sort that is still lower), or null when none exists.
     */
    public function findPreviousBySort(int $userId, int $sort): ?Album;

    /**
     * Find the user's album positioned directly below the given sort value
     * (the smallest sort that is still greater), or null when none exists.
     */
    public function findNextBySort(int $userId, int $sort): ?Album;

    /**
     * Store a new sort value for the album.
     */
    public function setSort(Album $album, int $sort): void;
}
