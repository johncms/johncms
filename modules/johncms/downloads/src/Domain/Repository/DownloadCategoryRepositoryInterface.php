<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Repository;

use Illuminate\Support\Collection;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;

interface DownloadCategoryRepositoryInterface
{
    public function findById(int $id): ?DownloadCategory;

    public function findByParentAndSlug(int $parentId, string $slug): ?DownloadCategory;

    /**
     * Every category, in the order of sort within its parent.
     *
     * @return Collection<int, DownloadCategory>
     */
    public function tree(): Collection;

    public function countChildren(int $categoryId): int;

    /** Files right in the category, those waiting for a moderator included. */
    public function countFiles(int $categoryId): int;

    /** The neighbour of the category on its level, above or below it, if there is one. */
    public function neighbour(DownloadCategory $category, bool $above): ?DownloadCategory;

    /**
     * @param array<string, mixed> $fields
     */
    public function create(array $fields): DownloadCategory;

    /**
     * @param array<string, mixed> $fields
     */
    public function update(DownloadCategory $category, array $fields): void;

    public function swapSort(DownloadCategory $first, DownloadCategory $second): void;
}
