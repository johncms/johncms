<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\DTO;

final readonly class PhotoViewDTO
{
    /** @param array<string, array{icon: string, value: string|int}> $metrics */
    public function __construct(
        public int $id,
        public string $userName,
        public string $albumName,
        public string $previewText,
        public string $previewPicture,
        public string $previewLarge,
        public string $detailUrl,
        public string $userAlbumsUrl,
        public string $userAlbumUrl,
        public string $commentsUrl,
        public int $commCount,
        public int $views,
        public array $metrics,
    ) {
    }
}
