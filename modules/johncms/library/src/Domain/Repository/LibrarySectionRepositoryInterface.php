<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Repository;

use Johncms\Modules\Library\Domain\Models\LibraryCategory;

interface LibrarySectionRepositoryInterface
{
    public function findById(int $id): ?LibraryCategory;

    /** @param array<string, mixed> $fields */
    public function create(array $fields): LibraryCategory;

    /** @param array<string, mixed> $fields */
    public function update(LibraryCategory $section, array $fields): void;

    /** Whether a section right under the parent, other than the excluded one, has the address. */
    public function hasSlug(int $parentId, string $slug, ?int $excludeId = null): bool;

    /** The place after the last section of the parent. */
    public function nextPosition(int $parentId): int;

    /**
     * The sections right under the parent in their order.
     *
     * @return list<int>
     */
    public function getChildrenIds(int $parentId): array;

    /**
     * Numbers the places of the sections in the order given.
     *
     * @param list<int> $ids
     */
    public function savePositions(array $ids): void;
}
