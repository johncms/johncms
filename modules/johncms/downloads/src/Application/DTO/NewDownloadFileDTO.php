<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;

/**
 * A file to be added to a section: the upload waiting on the disk and what the record says of it.
 * An empty slug is made from the title.
 */
final readonly class NewDownloadFileDTO
{
    public function __construct(
        public int $categoryId,
        public string $directory,
        public string $uploadPath,
        public string $fileName,
        public string $title,
        public string $linkText,
        public string $description,
        public int $authorId,
        public bool $published,
        public string $slug = '',
        public MetaTags $meta = new MetaTags(),
    ) {
    }
}
