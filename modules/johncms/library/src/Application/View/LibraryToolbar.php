<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\View;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

/**
 * The chips above the listings of the library: what the components/toolbar.twig template reads.
 */
final readonly class LibraryToolbar
{
    public function __construct(
        private AccessCheckerInterface $access,
        private LibraryTextRepositoryInterface $articles,
    ) {
    }

    /**
     * @param string $current Key of the listing the visitor is on: new, search, top, comments, premod; empty elsewhere.
     * @return array{current: string, new: int, premod: int|null}
     */
    public function data(string $current = ''): array
    {
        return [
            'current' => $current,
            'new'     => $this->articles->countNew(),
            // Null hides the chip from those who do not moderate.
            'premod'  => $this->access->allows(LibraryPermissions::MODERATE) ? $this->articles->countAwaitingModeration() : null,
        ];
    }
}
