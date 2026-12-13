<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Infrastructure\Persistence\Repository;

use Illuminate\Support\Collection;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;

final class DownloadCategoryRepository implements DownloadCategoryRepositoryInterface
{
    public function findById(int $id): ?DownloadCategory
    {
        return DownloadCategory::query()->find($id);
    }

    public function findByParentAndSlug(int $parentId, string $slug): ?DownloadCategory
    {
        return DownloadCategory::query()
            ->where('refid', $parentId)
            ->where('slug', $slug)
            ->first();
    }

    public function tree(): Collection
    {
        /** @var Collection<int, DownloadCategory> $categories */
        $categories = DownloadCategory::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return $categories;
    }

    public function countChildren(int $categoryId): int
    {
        return DownloadCategory::query()->where('refid', $categoryId)->count();
    }

    public function countFiles(int $categoryId): int
    {
        return DownloadFile::query()->where('refid', $categoryId)->count();
    }

    public function neighbour(DownloadCategory $category, bool $above): ?DownloadCategory
    {
        /** @var DownloadCategory|null $neighbour */
        $neighbour = DownloadCategory::query()
            ->where('refid', $category->refid)
            ->where('sort', $above ? '<' : '>', $category->sort)
            ->orderBy('sort', $above ? 'desc' : 'asc')
            ->first();

        return $neighbour;
    }

    public function create(array $fields): DownloadCategory
    {
        return DownloadCategory::query()->create($fields);
    }

    public function update(DownloadCategory $category, array $fields): void
    {
        $category->update($fields);
    }

    public function swapSort(DownloadCategory $first, DownloadCategory $second): void
    {
        [$first->sort, $second->sort] = [$second->sort, $first->sort];
        $first->save();
        $second->save();
    }
}
