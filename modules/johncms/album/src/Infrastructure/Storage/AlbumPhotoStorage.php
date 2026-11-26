<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Infrastructure\Storage;

use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoFileMissingException;
use Johncms\Modules\Album\Application\Services\AlbumPhotoStorageInterface;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Johncms\Storage\StorageRegistryInterface;

/** Resolves album images on the legacy or private disk while the photos are being migrated. */
final readonly class AlbumPhotoStorage implements AlbumPhotoStorageInterface
{
    public function __construct(
        private StorageInterface $storage,
        private StorageInterface $privateDisk,
        private StorageRegistryInterface $disks,
        private AlbumPhotoRepositoryInterface $photos,
    ) {
    }

    private function path(int $userId, string $name): string
    {
        // The name comes out of the database, and it ends up in a path: an old row with a
        // directory separator in it must not be able to reach outside the album.
        $baseName = basename(str_replace('\\', '/', $name));
        if ($baseName === '' || $baseName === '.' || $baseName === '..') {
            throw new StorageException('Invalid album file name.');
        }

        return 'users/album/' . $userId . '/' . $baseName;
    }

    public function withPhotoSource(AlbumPhoto $photo, callable $read): mixed
    {
        try {
            return $this->read($photo, $read);
        } catch (AlbumPhotoFileMissingException $missing) {
            $current = $this->photos->findById($photo->id);
            if (
                $current === null
                || $current->album_id !== $photo->album_id
                || ($current->disk === $photo->disk && $current->img_name === $photo->img_name)
            ) {
                throw $missing;
            }

            return $this->read($current, $read);
        }
    }

    /**
     * @template T
     * @param callable(StorageInterface, string, string): T $read
     * @return T
     */
    private function read(AlbumPhoto $photo, callable $read): mixed
    {
        $diskName = $photo->disk ?? $this->disks->defaultName();
        $disk = $this->disk($photo->disk);
        $name = $photo->img_name;
        if (! $this->exists($photo->user_id, $name, $photo->disk)) {
            if ($photo->disk !== null || ! $this->exists($photo->user_id, $photo->tmb_name)) {
                throw new AlbumPhotoFileMissingException();
            }
            $name = $photo->tmb_name;
        }
        $path = $this->path($photo->user_id, $name);

        try {
            return $read($disk, $diskName, $path);
        } catch (StorageException | ImageProcessingException $exception) {
            if ($disk->exists($path)) {
                throw $exception;
            }

            throw new AlbumPhotoFileMissingException();
        }
    }

    public function exists(int $userId, string $name, ?string $disk = null): bool
    {
        return $name !== '' && $this->disk($disk)->exists($this->path($userId, $name));
    }

    public function store(int $userId, string $name, callable $generate, ?string $disk = null): void
    {
        $this->disk($disk)->storeGenerated($this->path($userId, $name), $generate);
    }

    public function delete(int $userId, string $name, ?string $disk = null): void
    {
        if ($name !== '') {
            $this->disk($disk)->delete($this->path($userId, $name));
        }
    }

    public function copyFromLegacy(int $userId, string $source, string $destination): array
    {
        $target = $this->path($userId, $destination);

        return $this->storage->withLocalCopy($this->path($userId, $source), function (string $local) use ($target): array {
            $size = filesize($local);
            if ($size === false) {
                throw new StorageException('Could not read the size of the old album image.');
            }

            $this->privateDisk->storeFile($target, $local);
            if ($this->privateDisk->size($target) !== $size) {
                throw new StorageException('The copied album image size differs from its source.');
            }

            $dimensions = @getimagesize($local);

            return $dimensions === false ? [null, null] : [$dimensions[0], $dimensions[1]];
        });
    }

    public function legacyFiles(): iterable
    {
        foreach ($this->storage->directories('users/album') as $directory) {
            $ownerId = basename($directory);
            if (! ctype_digit($ownerId) || (string) (int) $ownerId !== $ownerId) {
                continue;
            }
            foreach ($this->storage->files($directory) as $path) {
                yield ['owner' => (int) $ownerId, 'name' => basename($path), 'path' => $path];
            }
        }
    }

    private function disk(?string $disk): StorageInterface
    {
        return match ($disk) {
            null               => $this->storage,
            self::PRIVATE_DISK => $this->privateDisk,
            default            => $this->disks->disk($disk),
        };
    }
}
