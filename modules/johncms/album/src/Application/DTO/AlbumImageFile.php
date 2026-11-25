<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\DTO;

final readonly class AlbumImageFile
{
    /** @param resource $stream */
    public function __construct(
        public mixed $stream,
        public int $size,
        public string $mime,
        public string $etag,
        public string $name,
    ) {
    }
}
