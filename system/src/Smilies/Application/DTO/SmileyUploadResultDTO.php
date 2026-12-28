<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\DTO;

final readonly class SmileyUploadResultDTO
{
    /**
     * @param list<string> $codes   The codes the added smilies were given.
     * @param list<string> $refused The names of the files that were not taken.
     */
    public function __construct(
        public array $codes,
        public array $refused,
    ) {
    }
}
