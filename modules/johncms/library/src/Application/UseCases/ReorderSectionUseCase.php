<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;

/**
 * Moves a section one place up or down among the sections beside it. The places are numbered anew,
 * so sections that share one still move. At the edge of its level nothing changes.
 */
final readonly class ReorderSectionUseCase
{
    public function __construct(
        private LibrarySectionRepositoryInterface $sections,
    ) {
    }

    public function execute(LibraryCategory $section, bool $up): void
    {
        $siblings = $this->sections->getChildrenIds((int) $section->getAttribute('parent'));
        $index = (int) array_search((int) $section->getKey(), $siblings, true);
        $swap = $up ? $index - 1 : $index + 1;

        if (isset($siblings[$swap])) {
            [$siblings[$index], $siblings[$swap]] = [$siblings[$swap], $siblings[$index]];
            $this->sections->savePositions(array_values($siblings));
        }
    }
}
