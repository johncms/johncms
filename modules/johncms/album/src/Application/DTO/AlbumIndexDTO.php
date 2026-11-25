<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\DTO;

final readonly class AlbumIndexDTO
{
    /**
     * @param list<PhotoViewDTO> $photos
     * @param list<array<string, mixed>> $owners
     */
    public function __construct(
        public int $albums,
        public int $photoCount,
        public int $newPhotos,
        public array $photos,
        public array $owners,
    ) {
    }
}
