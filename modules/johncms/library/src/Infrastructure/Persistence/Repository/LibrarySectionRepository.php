<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Infrastructure\Persistence\Repository;

use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;

final readonly class LibrarySectionRepository implements LibrarySectionRepositoryInterface
{
    public function findById(int $id): ?LibraryCategory
    {
        return LibraryCategory::query()->find($id);
    }

    public function create(array $fields): LibraryCategory
    {
        return LibraryCategory::query()->create($fields);
    }

    public function update(LibraryCategory $section, array $fields): void
    {
        $section->update($fields);
    }

    public function hasSlug(int $parentId, string $slug, ?int $excludeId = null): bool
    {
        return LibraryCategory::query()
            ->where('parent', $parentId)
            ->where('slug', $slug)
            ->when($excludeId !== null, static fn ($query) => $query->where('id', '!=', $excludeId))
            ->exists();
    }

    public function nextPosition(int $parentId): int
    {
        return (int) LibraryCategory::query()->where('parent', $parentId)->max('pos') + 1;
    }

    public function getChildrenIds(int $parentId): array
    {
        return array_values(array_map(
            'intval',
            LibraryCategory::query()->where('parent', $parentId)->orderBy('pos')->orderBy('id')->pluck('id')->all()
        ));
    }

    public function savePositions(array $ids): void
    {
        foreach ($ids as $index => $id) {
            LibraryCategory::query()->whereKey($id)->update(['pos' => $index + 1]);
        }
    }
}
