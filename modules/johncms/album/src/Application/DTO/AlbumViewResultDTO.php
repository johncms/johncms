<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\DTO;

final readonly class AlbumViewResultDTO
{
    /**
     * @param list<PhotoViewDTO> $photos
     */
    public function __construct(
        public int $albumId,
        public int $ownerId,
        public string $albumName,
        public string $ownerName,
        public string $description,
        public int $accessMode,
        public array $photos,
        public bool $hasAddPhoto,
        public bool $isUnlocked,
    ) {
    }
}
