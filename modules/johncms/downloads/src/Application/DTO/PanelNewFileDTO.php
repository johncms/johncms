<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;

/**
 * What the form of a new file in the panel sends. The upload is its path on the disk; a file that
 * did not arrive leaves it empty, with the reason in uploadRefusal when there is one.
 */
final readonly class PanelNewFileDTO
{
    public function __construct(
        public int $sectionId,
        public string $title = '',
        public string $slug = '',
        public bool $slugLinked = true,
        public string $linkText = '',
        public string $description = '',
        public string $uploadPath = '',
        public string $uploadName = '',
        public string $uploadRefusal = '',
        public MetaTags $meta = new MetaTags(),
    ) {
    }
}
