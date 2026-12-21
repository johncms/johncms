<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\View;

use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

/**
 * The chips above the listings of the library: what the components/toolbar.twig template reads.
 */
final readonly class LibraryToolbar
{
    public function __construct(
        private LibraryTextRepositoryInterface $articles,
    ) {
    }

    /**
     * @param string $current Key of the listing the visitor is on: new, search, top, comments; empty elsewhere.
     * @return array{current: string, new: int}
     */
    public function data(string $current = ''): array
    {
        return [
            'current' => $current,
            'new'     => $this->articles->countNew(),
        ];
    }
}
