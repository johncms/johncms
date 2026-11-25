<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\DTO\EditAlbumContextDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\AlbumOwnerNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class GetEditAlbumContextUseCase
{
    public function __construct(
        private AlbumManagement $management,
        private AlbumRepositoryInterface $albumRepository,
    ) {
    }

    /**
     * Resolve the context for creating a new album for the given user.
     */
    public function forCreate(int $ownerId): EditAlbumContextDTO
    {
        if ($this->albumRepository->findUserById($ownerId) === null) {
            throw new AlbumOwnerNotFoundException();
        }

        $this->management->ensureAllowed($ownerId);

        return new EditAlbumContextDTO(ownerId: $ownerId);
    }

    /**
     * Resolve the context for editing an existing album.
     */
    public function forEdit(int $albumId): EditAlbumContextDTO
    {
        $album = $this->albumRepository->findById($albumId);
        if ($album === null) {
            throw new AlbumNotFoundException();
        }

        $this->management->ensureAllowed($album->user_id);

        return new EditAlbumContextDTO(ownerId: $album->user_id, album: $album);
    }
}
