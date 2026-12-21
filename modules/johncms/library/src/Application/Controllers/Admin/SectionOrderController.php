<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Modules\Library\Application\UseCases\ReorderSectionUseCase;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Moves a section of the library one place up or down on its level, from the menu of its row in
 * the tree of the panel.
 */
final readonly class SectionOrderController
{
    public function __construct(
        private LibrarySectionRepositoryInterface $sections,
        private ReorderSectionUseCase $reorder,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $section = $this->sections->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
        $direction = $request->body('direction');

        if ($direction === 'up' || $direction === 'down') {
            $this->reorder->execute($section, $direction === 'up');
        }

        return new RedirectResponse(SectionListController::URL);
    }
}
