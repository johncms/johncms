<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

/** What the form of a file in the panel sends. */
final readonly class FileEditDTO
{
    /**
     * @param array<string, string>|null $audioTags The ID3 tags; null when the form had none.
     */
    public function __construct(
        public string $title,
        public string $linkText,
        public string $description,
        public ?array $audioTags = null,
    ) {
    }
}
