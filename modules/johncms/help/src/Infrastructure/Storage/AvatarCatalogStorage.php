<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Infrastructure\Storage;

use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Johncms\Users\UserImages;
use Psr\Log\LoggerInterface;

final readonly class AvatarCatalogStorage implements AvatarFilesInterface
{
    private const string DIRECTORY = 'avatars';

    /** The size of an avatar a member uploads. */
    private const int SIZE = 400;

    private const int QUALITY = 90;

    public function __construct(
        private StorageInterface $storage,
        private ImageProcessorInterface $images,
        private UserImages $userImages,
        private LoggerInterface $logger,
    ) {
    }

    public function add(string $localPath): string
    {
        // A name never used before: a browser may keep the picture for as long as it likes.
        $path = self::DIRECTORY . '/' . bin2hex(random_bytes(16)) . '.webp';

        $this->storage->storeGenerated(
            $path,
            fn (string $target) => $this->images->saveCroppedDown(
                source: $localPath,
                target: $target,
                width: self::SIZE,
                height: self::SIZE,
                quality: self::QUALITY,
            )
        );

        return $path;
    }

    public function url(string $path): string
    {
        return $this->storage->url($path);
    }

    public function copyToUser(string $path, int $userId): void
    {
        $this->storage->withLocalCopy($path, function (string $source) use ($userId): void {
            $this->userImages->storeAvatar(
                $userId,
                fn (string $target) => $this->images->saveConverted($source, $target, self::QUALITY)
            );
        });
    }

    public function delete(iterable $paths): void
    {
        foreach ($paths as $path) {
            try {
                $this->storage->delete($path);
            } catch (StorageException $exception) {
                $this->logger->warning('An avatar of the catalogue was not deleted.', ['path' => $path, 'exception' => $exception]);
            }
        }
    }
}
