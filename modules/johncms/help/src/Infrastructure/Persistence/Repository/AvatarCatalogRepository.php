<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Infrastructure\Persistence\Repository;

use Carbon\Carbon;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;

final class AvatarCatalogRepository implements AvatarCatalogRepositoryInterface
{
    private const string IMPORTS = 'help_avatar_imports';

    public function getSets(): Collection
    {
        return AvatarSet::query()->withCount('avatars')->orderBy('sort')->orderBy('id')->get();
    }

    public function getVisibleSets(): Collection
    {
        return AvatarSet::query()
            ->where('active', true)
            ->whereHas('avatars')
            ->withCount('avatars')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    public function hasVisibleAvatars(): bool
    {
        return AvatarSet::query()->where('active', true)->whereHas('avatars')->exists();
    }

    public function findSet(int $id): ?AvatarSet
    {
        return AvatarSet::query()->find($id);
    }

    public function findVisibleSet(int $id): ?AvatarSet
    {
        return AvatarSet::query()->where('active', true)->find($id);
    }

    public function createSet(array $names, bool $active): AvatarSet
    {
        return AvatarSet::query()->create([
            'names'  => $names,
            'active' => $active,
            'sort'   => (int) AvatarSet::query()->max('sort') + 1,
        ]);
    }

    public function updateSet(AvatarSet $set, array $names, bool $active): void
    {
        $set->update(['names' => $names, 'active' => $active]);
    }

    public function saveOrder(array $ids): void
    {
        foreach ($ids as $position => $id) {
            AvatarSet::query()->whereKey($id)->update(['sort' => $position + 1]);
        }
    }

    public function deleteSet(int $id): void
    {
        Avatar::query()->where('set_id', $id)->delete();
        AvatarSet::query()->whereKey($id)->delete();
    }

    public function countAvatars(int $setId): int
    {
        return Avatar::query()->where('set_id', $setId)->count();
    }

    public function getAvatars(int $setId, ?int $limit = null, int $offset = 0): Collection
    {
        return Avatar::query()
            ->where('set_id', $setId)
            ->orderBy('id')
            ->when($limit !== null, static fn ($query) => $query->limit($limit)->offset($offset))
            ->get();
    }

    public function getAvatarsByIds(int $setId, array $ids): Collection
    {
        return Avatar::query()->where('set_id', $setId)->whereKey($ids)->orderBy('id')->get();
    }

    public function findAvatar(int $setId, int $id): ?Avatar
    {
        return Avatar::query()->where('set_id', $setId)->find($id);
    }

    public function addAvatar(int $setId, string $path): Avatar
    {
        return Avatar::query()->create(['set_id' => $setId, 'path' => $path]);
    }

    public function moveAvatars(array $ids, int $setId): void
    {
        Avatar::query()->whereKey($ids)->update(['set_id' => $setId]);
    }

    public function deleteAvatars(array $ids): void
    {
        Avatar::query()->whereKey($ids)->delete();
    }

    public function isImported(string $source): bool
    {
        return Capsule::table(self::IMPORTS)->where('source', $source)->exists();
    }

    public function markImported(string $source): void
    {
        Capsule::table(self::IMPORTS)->insert(['source' => $source, 'imported_at' => Carbon::now()]);
    }
}
