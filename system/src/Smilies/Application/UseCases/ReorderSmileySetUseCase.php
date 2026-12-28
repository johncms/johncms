<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesMap;

/**
 * Changes places with the set above or below.
 */
final readonly class ReorderSmileySetUseCase
{
    public function __construct(
        private SmileyRepositoryInterface $repository,
        private SmiliesMap $map,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(SmileySet $set, bool $up): void
    {
        $this->transactions->run(function () use ($set, $up): void {
            $ids = $this->repository->getSets()->map(static fn (SmileySet $item): int => $item->id)->values()->all();
            $position = array_search($set->id, $ids, true);
            if ($position === false) {
                return;
            }

            $neighbour = $up ? $position - 1 : $position + 1;
            if (! isset($ids[$neighbour])) {
                return;
            }

            [$ids[$position], $ids[$neighbour]] = [$ids[$neighbour], $ids[$position]];
            $this->repository->saveOrder(array_values($ids));
            $this->map->refresh();
        });
    }
}
