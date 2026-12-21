<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/**
 * Counts again the files of every category, its subcategories included.
 */
final readonly class RecountCategoriesUseCase
{
    public function execute(): void
    {
        DownloadCategory::query()->each(function (DownloadCategory $category): void {
            $count = DownloadFile::query()
                ->where(DownloadFile::PUBLISHED)
                ->where('dir', 'like', $category->dir . '%')
                ->count();
            $category->update(['total' => $count]);
        });
    }

    public function incrementCategoryAndParents(int $categoryId): void
    {
        $ids = [];
        $currentId = $categoryId;
        while ($currentId !== 0) {
            $ids[] = $currentId;
            $category = DownloadCategory::query()->select('refid')->find($currentId);
            if ($category === null) {
                break;
            }
            $currentId = (int) $category->refid;
        }

        if ($ids !== []) {
            DownloadCategory::query()->whereIn('id', $ids)->increment('total');
        }
    }
}
