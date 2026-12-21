<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Profile\Application\Exceptions\ImageUploadException;
use Johncms\Storage\StorageException;
use Johncms\Users\UserImages;

final readonly class UploadAvatarUseCase
{
    /** Three times the largest avatar of the site, 128 pixels on the profile, for the screens of phones. */
    private const int SIZE = 400;
    private const int QUALITY = 90;

    public function __construct(
        private ImageProcessorInterface $imageProcessor,
        private UserImages $userImages,
    ) {
    }

    public function execute(int $userId, UploadedFileDTO $file): void
    {
        $maxKb = (int) config('johncms')['flsz'];
        if ($file->size > 1024 * $maxKb) {
            throw new ImageUploadException(__('The weight of the file exceeds') . ' ' . $maxKb . 'kb.');
        }

        try {
            $this->userImages->storeAvatar(
                $userId,
                fn(string $target) => $this->imageProcessor->saveCroppedDown(
                    source: $file->tmpPath,
                    target: $target,
                    width: self::SIZE,
                    height: self::SIZE,
                    quality: self::QUALITY,
                )
            );
        } catch (ImageProcessingException | StorageException $exception) {
            throw new ImageUploadException($exception->getMessage());
        }
    }
}
