<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

/** What the form of a file in the panel sends. */
final readonly class FileEditDTO
{
    public function __construct(
        public string $title,
        public string $linkText,
        public string $description,
    ) {
    }
}
