<?php

declare(strict_types=1);

namespace Johncms\Smilies\Domain;

use Johncms\Storage\StorageException;

/** The pictures of the smilies. */
interface SmileyFilesInterface
{
    /** The longest side of an uploaded picture, in pixels. */
    public const int MAX_SIDE = 300;

    /** The largest uploaded file, in bytes. */
    public const int MAX_BYTES = 512 * 1024;

    /**
     * Keeps a picture as it is, since processing it would stop an animation.
     *
     * @param bool $limited Whether the limits above apply: a picture the site already has is taken whatever its size.
     * @return string The path on the disk.
     * @throws SmileyPictureException The file is not a picture of a known format, or is too large.
     * @throws StorageException
     */
    public function add(string $localPath, bool $limited = true): string;

    public function url(string $path): string;

    /** @param iterable<string> $paths */
    public function delete(iterable $paths): void;
}
