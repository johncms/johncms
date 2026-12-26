<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;

/**
 * What the form of a category of the downloads sends. The folder is named once, when the category
 * is created: it is a directory on disk, and the paths of its files are stored with its name.
 * The address follows the title while it is linked to it, otherwise it is what was typed.
 */
final readonly class CategoryFormDTO
{
    public function __construct(
        public int $parentId,
        public string $title,
        public string $folder = '',
        public string $description = '',
        public bool $uploadsAllowed = false,
        public string $extensions = '',
        public string $slug = '',
        public bool $slugLinked = true,
        public MetaTags $meta = new MetaTags(),
    ) {
    }
}
