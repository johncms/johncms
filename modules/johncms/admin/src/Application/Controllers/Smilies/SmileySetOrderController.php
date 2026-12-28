<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Request;
use Johncms\Smilies\Application\UseCases\ReorderSmileySetUseCase;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

final readonly class SmileySetOrderController
{
    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private ReorderSmileySetUseCase $reorder,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $set = $this->smilies->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
        $direction = $request->body('direction');

        if ($direction === 'up' || $direction === 'down') {
            $this->reorder->execute($set, $direction === 'up');
        }

        return new RedirectResponse(SmileySetListController::URL);
    }
}
