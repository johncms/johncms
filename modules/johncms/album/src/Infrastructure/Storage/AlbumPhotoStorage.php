<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Infrastructure\Storage;

use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoFileMissingException;
use Johncms\Modules\Album\Application\Services\AlbumPhotoStorageInterface;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Storage\StorageRegistryInterface;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;

/**
 * Where the pictures of the albums live.
 *
 * The names of the two files of a photo are columns of the row (`img_name`, `tmb_name`); the
 * directory they sit in is the one thing the module decides, and it used to be spelled out in
 * six use cases at once.
 */
final readonly class AlbumPhotoStorage implements AlbumPhotoStorageInterface
{
    public function __construct(
        private StorageInterface $storage,
        private StorageRegistryInterface $disks,
        private AlbumPhotoRepositoryInterface $photos,
    ) {
    }

    /**
     * Path of one file of a photo on the disk.
     *
     * Public because a picture is copied to the profile from here, and a copy needs the address
     * of both sides.
     */
    public function path(int $userId, string $name): string
    {
        // The name comes out of the database, and it ends up in a path: an old row with a
        // directory separator in it must not be able to reach outside the album.
        return 'users/album/' . $userId . '/' . basename($name);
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
        $disk = $this->disks->disk($diskName);
        $path = $this->path($photo->user_id, $photo->img_name);
        if ($photo->img_name === '' || ! $disk->exists($path)) {
            throw new AlbumPhotoFileMissingException();
        }

        try {
            return $read($disk, $diskName, $path);
        } catch (StorageException | ImageProcessingException $exception) {
            if ($disk->exists($path)) {
                throw $exception;
            }

            throw new AlbumPhotoFileMissingException();
        }
    }

    public function exists(int $userId, string $name): bool
    {
        return $name !== '' && $this->storage->exists($this->path($userId, $name));
    }

    public function withLocalCopy(int $userId, string $name, callable $handle): mixed
    {
        return $this->storage->withLocalCopy($this->path($userId, $name), $handle);
    }

    /**
     * Address of the picture, or an empty string when the file is missing — a row whose file
     * somebody deleted by hand is a state the album has always tolerated.
     */
    public function url(int $userId, string $name): string
    {
        return $this->exists($userId, $name) ? $this->storage->url($this->path($userId, $name)) : '';
    }

    /**
     * @param callable(string): void $generate Writes the picture to the path it is given.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function store(int $userId, string $name, callable $generate): void
    {
        $this->storage->storeGenerated($this->path($userId, $name), $generate);
    }

    public function delete(int $userId, string $name): void
    {
        if ($name === '') {
            return;
        }

        $this->storage->delete($this->path($userId, $name));
    }
}
