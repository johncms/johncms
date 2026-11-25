<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class GetUploadPhotoContextUseCase
{
    public function __construct(
        private AlbumManagement $management,
        private AlbumRepositoryInterface $albumRepository,
    ) {
    }

    public function execute(int $albumId): Album
    {
        $album = $this->albumRepository->findById($albumId);
        if ($album === null) {
            throw new AlbumNotFoundException();
        }

        $this->management->ensureAllowed($album->user_id);

        return $album;
    }
}
