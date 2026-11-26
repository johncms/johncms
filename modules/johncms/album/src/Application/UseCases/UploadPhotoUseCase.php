<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Album\Application\Exceptions\ImageUploadException;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Modules\Album\Application\Services\AlbumPhotoStorageInterface;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class UploadPhotoUseCase
{
    private const MAX_DESCRIPTION_LENGTH = 1500;
    private const ORIGINAL_WIDTH = 1920;
    private const ORIGINAL_HEIGHT = 1080;

    public function __construct(
        private ImageProcessorInterface $imageProcessor,
        private AlbumPhotoRepositoryInterface $photoRepository,
        private AlbumPhotoStorageInterface $photos,
        private RecentPublicPhotos $recentPhotos,
        private AlbumRepositoryInterface $albums,
        private TransactionManagerInterface $transactions,
        private LoggerInterface $logger,
    ) {
    }

    public function execute(Album $album, UploadedFileDTO $file, string $description): int
    {
        $maxKb = (int) config('johncms')['flsz'];
        if ($file->size > 1024 * $maxKb) {
            throw new ImageUploadException(__('The weight of the file exceeds') . ' ' . $maxKb . 'kb.');
        }

        $name = bin2hex(random_bytes(20)) . '.jpg';
        $disk = AlbumPhotoStorageInterface::PRIVATE_DISK;
        $width = null;
        $height = null;
        try {
            $this->photos->store($album->user_id, $name, function (string $target) use ($file, &$width, &$height): void {
                $this->imageProcessor->saveScaledDown($file->tmpPath, $target, self::ORIGINAL_WIDTH, self::ORIGINAL_HEIGHT, 85);
                $dimensions = @getimagesize($target);
                if ($dimensions === false) {
                    throw new ImageProcessingException('The generated album photo could not be read.');
                }
                [$width, $height] = $dimensions;
            }, $disk);

            $photo = $this->transactions->run(function () use ($album, $name, $description, $disk, $width, $height): AlbumPhoto {
                $current = $this->albums->lockById($album->id);
                if ($current === null) {
                    throw new ImageUploadException(__('Wrong data'));
                }

                return $this->photoRepository->create(
                    albumId: $current->id,
                    userId: $current->user_id,
                    imgName: $name,
                    tmbName: '',
                    description: mb_substr($description, 0, self::MAX_DESCRIPTION_LENGTH),
                    time: time(),
                    access: (int) $current->access,
                    disk: $disk,
                    width: $width,
                    height: $height,
                );
            });
        } catch (Throwable $failure) {
            try {
                $this->photos->delete($album->user_id, $name, $disk);
            } catch (StorageException $cleanupFailure) {
                $this->logger->error('Could not remove a failed album upload.', ['album_id' => $album->id, 'exception' => $cleanupFailure]);
            }

            if ($failure instanceof ImageProcessingException || $failure instanceof StorageException) {
                $this->logger->error('Could not store an album photo.', ['album_id' => $album->id, 'exception' => $failure]);
                throw new ImageUploadException(__('The photo could not be uploaded.'));
            }

            throw $failure;
        }

        $this->recentPhotos->invalidate();

        return $photo->id;
    }
}
