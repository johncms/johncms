<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\DTO\DeleteAlbumContextDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class GetDeleteAlbumContextUseCase
{
    public function __construct(
        private AlbumManagement $management,
        private AlbumRepositoryInterface $albumRepository,
    ) {
    }

    public function execute(int $albumId): DeleteAlbumContextDTO
    {
        $album = $this->albumRepository->findById($albumId);
        if ($album === null) {
            throw new AlbumNotFoundException();
        }

        $this->management->ensureAllowed($album->user_id);

        return new DeleteAlbumContextDTO(album: $album);
    }
}
