<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumPhotoStorageInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Storage\StorageInterface;
use Johncms\Users\UserImages;

final readonly class CopyPhotoToProfileUseCase
{
    public function __construct(
        private CurrentUser $currentUser,
        private AlbumPhotoRepositoryInterface $photos,
        private AlbumPhotoStorageInterface $storage,
        private ImageProcessorInterface $images,
        private UserImages $userImages,
    ) {
    }

    public function execute(int $photoId): void
    {
        $photo = $this->photos->findById($photoId);
        if ($photo === null || $photo->album === null) {
            throw new AlbumPhotoNotFoundException();
        }

        $userId = $this->currentUser->id();
        if ($photo->album->user_id !== $userId) {
            throw new AlbumEditForbiddenException();
        }

        $this->storage->withPhotoSource($photo, function (StorageInterface $disk, string $diskName, string $path) use ($userId): void {
            $disk->withLocalCopy($path, function (string $source) use ($userId): void {
                $this->userImages->storePhoto(
                    userId: $userId,
                    generate: fn (string $target) => $this->images->saveConverted($source, $target, 85),
                    generatePreview: fn (string $target) => $this->images->saveScaledDown($source, $target, 400, 300, 85),
                );
            });
        });
    }
}
