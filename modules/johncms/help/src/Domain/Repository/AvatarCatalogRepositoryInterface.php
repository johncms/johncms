<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;

interface AvatarCatalogRepositoryInterface
{
    /**
     * Every set in its order, with the number of its avatars.
     *
     * @return Collection<int, AvatarSet>
     */
    public function getSets(): Collection;

    /**
     * The sets the members see: switched on and holding something.
     *
     * @return Collection<int, AvatarSet>
     */
    public function getVisibleSets(): Collection;

    public function hasVisibleAvatars(): bool;

    public function findSet(int $id): ?AvatarSet;

    public function findVisibleSet(int $id): ?AvatarSet;

    /** @param array<string, string> $names By the code of the language. */
    public function createSet(array $names, bool $active): AvatarSet;

    /** @param array<string, string> $names By the code of the language; the former ones are replaced. */
    public function updateSet(AvatarSet $set, array $names, bool $active): void;

    /** @param list<int> $ids The sets in the order they are to stand. */
    public function saveOrder(array $ids): void;

    /** Deletes the set and the rows of its avatars; the files are not touched. */
    public function deleteSet(int $id): void;

    public function countAvatars(int $setId): int;

    /** @return Collection<int, Avatar> */
    public function getAvatars(int $setId, ?int $limit = null, int $offset = 0): Collection;

    /**
     * Of the given avatars, those of the set.
     *
     * @param list<int> $ids
     * @return Collection<int, Avatar>
     */
    public function getAvatarsByIds(int $setId, array $ids): Collection;

    public function findAvatar(int $setId, int $id): ?Avatar;

    public function addAvatar(int $setId, string $path): Avatar;

    /** @param list<int> $ids */
    public function moveAvatars(array $ids, int $setId): void;

    /** @param list<int> $ids */
    public function deleteAvatars(array $ids): void;

    public function isImported(string $source): bool;

    public function markImported(string $source): void;
}
