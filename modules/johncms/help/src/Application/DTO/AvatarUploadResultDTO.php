<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\DTO;

final readonly class AvatarUploadResultDTO
{
    /** @param list<string> $refused Names of the files that were not taken. */
    public function __construct(
        public int $added,
        public array $refused,
    ) {
    }
}
