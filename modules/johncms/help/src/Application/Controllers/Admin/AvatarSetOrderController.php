<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Modules\Help\Application\UseCases\ReorderAvatarSetUseCase;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

final readonly class AvatarSetOrderController
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private ReorderAvatarSetUseCase $reorder,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $set = $this->catalog->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
        $direction = $request->body('direction');

        if ($direction === 'up' || $direction === 'down') {
            $this->reorder->execute($set, $direction === 'up');
        }

        return new RedirectResponse(AvatarSetListController::URL);
    }
}
