<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;

/**
 * Moves a category one place up or down among the categories of its parent, by swapping it with
 * its neighbour. At the edge of its level nothing changes.
 */
final readonly class ReorderDownloadCategoryUseCase
{
    public function __construct(
        private DownloadCategoryRepositoryInterface $categories,
    ) {
    }

    public function execute(DownloadCategory $category, bool $up): void
    {
        $neighbour = $this->categories->neighbour($category, $up);

        if ($neighbour !== null) {
            $this->categories->swapSort($category, $neighbour);
        }
    }
}
