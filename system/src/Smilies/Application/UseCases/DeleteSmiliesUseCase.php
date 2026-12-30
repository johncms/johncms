<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesMap;

/**
 * Deletes smilies for good, their pictures included. The texts are not touched: the code stays in
 * them as it was written.
 */
final readonly class DeleteSmiliesUseCase
{
    public function __construct(
        private SmileyRepositoryInterface $repository,
        private SmileyFilesInterface $files,
        private SmiliesMap $map,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /** @param Collection<int, Smiley> $smilies */
    public function execute(Collection $smilies): void
    {
        $this->delete($smilies, fn () => $this->repository->deleteSmilies(
            array_values($smilies->map(static fn (Smiley $smiley): int => $smiley->id)->all())
        ));
    }

    public function deleteSet(SmileySet $set): void
    {
        $this->delete($this->repository->getSmilies($set->id), fn () => $this->repository->deleteSet($set->id));
    }

    /**
     * @param Collection<int, Smiley> $smilies
     * @param callable(): void        $delete
     */
    private function delete(Collection $smilies, callable $delete): void
    {
        $this->transactions->run(function () use ($smilies, $delete): void {
            $paths = $smilies->flatMap(static fn (Smiley $smiley): array => array_filter([$smiley->path, $smiley->still]))->all();
            $delete();
            $this->map->refresh();
            $this->transactions->afterCommit(fn () => $this->files->delete($paths));
        });
    }
}
