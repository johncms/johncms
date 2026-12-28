<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Domain\Storage;

use Johncms\Image\ImageProcessingException;
use Johncms\Storage\StorageException;

/**
 * The pictures of the catalogue of avatars: each is a square WebP file under a name of its own.
 */
interface AvatarFilesInterface
{
    /**
     * Crops the picture to a square, makes a large one smaller and keeps it.
     *
     * @return string The path of the kept picture.
     * @throws ImageProcessingException When the file is not a picture.
     * @throws StorageException
     */
    public function add(string $localPath): string;

    public function url(string $path): string;

    /**
     * Puts the picture on the profile of the user.
     *
     * @throws ImageProcessingException
     * @throws StorageException
     */
    public function copyToUser(string $path, int $userId): void;

    /**
     * A picture that cannot be deleted is written to the log and left: nothing points at it.
     *
     * @param iterable<string> $paths
     */
    public function delete(iterable $paths): void;
}
