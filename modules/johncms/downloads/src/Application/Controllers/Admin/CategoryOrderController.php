<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\UseCases\ReorderDownloadCategoryUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Moves a category of the downloads one place up or down on its level, from the menu of its row
 * in the tree of the panel.
 */
final readonly class CategoryOrderController
{
    public function __construct(
        private DownloadCategoryRepositoryInterface $categories,
        private ReorderDownloadCategoryUseCase $reorder,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $category = $this->categories->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');

        $this->reorder->execute($category, $request->body('direction') === 'up');

        return new RedirectResponse(DownloadsAdminTabs::SECTIONS_URL);
    }
}
