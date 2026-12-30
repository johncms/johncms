<?php

declare(strict_types=1);

namespace Johncms\Smilies\Infrastructure;

use Carbon\Carbon;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyCode;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;

final class EloquentSmileyRepository implements SmileyRepositoryInterface
{
    private const string IMPORTS = 'smiley_imports';

    public function getSets(): Collection
    {
        return SmileySet::query()->withCount('smilies')->orderBy('sort')->orderBy('id')->get();
    }

    public function getSetsWithSmilies(): Collection
    {
        return SmileySet::query()->with('smilies.codes')->orderBy('sort')->orderBy('id')->get();
    }

    public function findSet(int $id): ?SmileySet
    {
        return SmileySet::query()->find($id);
    }

    public function createSet(array $names, bool $staff, bool $active): SmileySet
    {
        return SmileySet::query()->create([
            'names'  => $names,
            'staff'  => $staff,
            'active' => $active,
            'sort'   => (int) SmileySet::query()->max('sort') + 1,
        ]);
    }

    public function updateSet(SmileySet $set, array $names, bool $staff, bool $active): void
    {
        $set->update(['names' => $names, 'staff' => $staff, 'active' => $active]);
    }

    public function saveOrder(array $ids): void
    {
        foreach ($ids as $position => $id) {
            SmileySet::query()->whereKey($id)->update(['sort' => $position + 1]);
        }
    }

    public function deleteSet(int $id): void
    {
        SmileyCode::query()->whereIn('smiley_id', Smiley::query()->select('id')->where('set_id', $id))->delete();
        Smiley::query()->where('set_id', $id)->delete();
        SmileySet::query()->whereKey($id)->delete();
    }

    public function countSmilies(int $setId): int
    {
        return Smiley::query()->where('set_id', $setId)->count();
    }

    public function getSmilies(int $setId, ?int $limit = null, int $offset = 0): Collection
    {
        return Smiley::query()
            ->with('codes')
            ->where('set_id', $setId)
            ->orderBy('id')
            ->when($limit !== null, static fn ($query) => $query->limit($limit)->offset($offset))
            ->get();
    }

    public function getSmiliesByIds(int $setId, array $ids): Collection
    {
        return Smiley::query()->with('codes')->where('set_id', $setId)->whereKey($ids)->orderBy('id')->get();
    }

    public function findSmiley(int $id): ?Smiley
    {
        return Smiley::query()->with('codes')->find($id);
    }

    public function addSmiley(int $setId, string $path, string $code, array $otherCodes = [], ?string $still = null): Smiley
    {
        $smiley = Smiley::query()->create(['set_id' => $setId, 'path' => $path, 'still' => $still, 'active' => true]);
        $this->addCode($smiley->id, $code, true);
        foreach ($otherCodes as $otherCode) {
            $this->addCode($smiley->id, $otherCode, false);
        }

        return $smiley;
    }

    public function updateSmiley(Smiley $smiley, int $setId, string $path, bool $active): void
    {
        $smiley->update([
            'set_id' => $setId,
            'path'   => $path,
            'still'  => $path === $smiley->path ? $smiley->still : null,
            'active' => $active,
        ]);
    }

    public function replaceCodes(int $smileyId, string $main, array $others): void
    {
        SmileyCode::query()->where('smiley_id', $smileyId)->delete();
        $this->addCode($smileyId, $main, true);
        foreach ($others as $code) {
            $this->addCode($smileyId, $code, false);
        }
    }

    public function setActive(array $ids, bool $active): void
    {
        Smiley::query()->whereKey($ids)->update(['active' => $active]);
    }

    public function moveSmilies(array $ids, int $setId): void
    {
        Smiley::query()->whereKey($ids)->update(['set_id' => $setId]);
    }

    public function deleteSmilies(array $ids): void
    {
        SmileyCode::query()->whereIn('smiley_id', $ids)->delete();
        Smiley::query()->whereKey($ids)->delete();
    }

    public function isImported(string $source): bool
    {
        return Capsule::table(self::IMPORTS)->where('source', $source)->exists();
    }

    public function markImported(string $source): void
    {
        Capsule::table(self::IMPORTS)->insert(['source' => $source, 'imported_at' => Carbon::now()]);
    }

    private function addCode(int $smileyId, string $code, bool $main): void
    {
        SmileyCode::query()->create(['smiley_id' => $smileyId, 'code' => $code, 'hash' => sha1($code), 'main' => $main]);
    }
}
