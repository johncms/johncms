<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\DTO;

/** What the password prompt of a protected album tells the visitor about it. */
final readonly class AlbumPasswordPromptDTO
{
    public function __construct(
        public int $albumId,
        public string $albumName,
        public int $ownerId,
        public string $ownerName,
    ) {
    }
}
