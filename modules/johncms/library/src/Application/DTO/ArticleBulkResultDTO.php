<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\DTO;

/**
 * What a bulk action did: the articles it changed, and those it left as they were — already
 * published, already hidden or already in the section.
 */
final readonly class ArticleBulkResultDTO
{
    public function __construct(
        public int $done,
        public int $skipped,
    ) {
    }
}
