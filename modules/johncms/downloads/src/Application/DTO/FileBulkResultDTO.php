<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

/**
 * What a bulk action did: the files it changed, and those it left as they were — already
 * accepted, already in the section, or missing on the disk.
 */
final readonly class FileBulkResultDTO
{
    public function __construct(
        public int $done,
        public int $skipped,
    ) {
    }
}
