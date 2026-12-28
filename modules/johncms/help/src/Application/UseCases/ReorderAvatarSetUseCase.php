<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;

/**
 * Changes places with the set above or below.
 */
final readonly class ReorderAvatarSetUseCase
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(AvatarSet $set, bool $up): void
    {
        $this->transactions->run(function () use ($set, $up): void {
            $ids = $this->catalog->getSets()->map(static fn (AvatarSet $item): int => $item->id)->values()->all();
            $position = array_search($set->id, $ids, true);
            if ($position === false) {
                return;
            }

            $neighbour = $up ? $position - 1 : $position + 1;
            if (! isset($ids[$neighbour])) {
                return;
            }

            [$ids[$position], $ids[$neighbour]] = [$ids[$neighbour], $ids[$position]];
            $this->catalog->saveOrder(array_values($ids));
        });
    }
}
