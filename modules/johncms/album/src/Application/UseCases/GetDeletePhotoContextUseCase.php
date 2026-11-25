<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;

final readonly class GetDeletePhotoContextUseCase
{
    public function __construct(
        private AlbumManagement $management,
        private AlbumPhotoRepositoryInterface $photoRepository,
    ) {
    }

    public function execute(int $photoId): AlbumPhoto
    {
        $photo = $this->photoRepository->findById($photoId);
        if ($photo === null) {
            throw new AlbumPhotoNotFoundException();
        }

        $this->management->ensureAllowed($photo->user_id);

        return $photo;
    }
}
