<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;

/** What the form of a file in the panel sends. The address follows the title only while linked to it. */
final readonly class FileEditDTO
{
    public function __construct(
        public string $title,
        public string $linkText,
        public string $description,
        public string $slug = '',
        public bool $slugLinked = false,
        public MetaTags $meta = new MetaTags(),
    ) {
    }
}
