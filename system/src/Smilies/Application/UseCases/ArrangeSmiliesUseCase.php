<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesMap;

/**
 * What is done to several smilies at once without losing any: hiding, showing, moving to another set.
 */
final readonly class ArrangeSmiliesUseCase
{
    public function __construct(
        private SmileyRepositoryInterface $repository,
        private SmiliesMap $map,
    ) {
    }

    /** @param Collection<int, Smiley> $smilies */
    public function setActive(Collection $smilies, bool $active): void
    {
        $this->repository->setActive($this->ids($smilies), $active);
        $this->map->refresh();
    }

    /** @param Collection<int, Smiley> $smilies */
    public function move(Collection $smilies, SmileySet $target): void
    {
        $this->repository->moveSmilies($this->ids($smilies), $target->id);
        $this->map->refresh();
    }

    /**
     * @param Collection<int, Smiley> $smilies
     * @return list<int>
     */
    private function ids(Collection $smilies): array
    {
        return array_values($smilies->map(static fn (Smiley $smiley): int => $smiley->id)->all());
    }
}
