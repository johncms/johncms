<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\DTO;

use Johncms\Http\UploadedFileDTO;

/** A smiley as the form sent it. */
final readonly class SmileyFormDTO
{
    /** @param list<string> $otherCodes */
    public function __construct(
        public string $code,
        public array $otherCodes,
        public int $setId,
        public bool $active,
        public ?UploadedFileDTO $picture = null,
    ) {
    }
}
