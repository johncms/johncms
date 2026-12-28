<?php

declare(strict_types=1);

namespace Johncms\Smilies\Infrastructure;

use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyPictureException;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Psr\Log\LoggerInterface;

final readonly class SmileyFiles implements SmileyFilesInterface
{
    private const string DIRECTORY = 'smilies';

    /** SVG is not here: it may carry a script. */
    private const array EXTENSIONS = [
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_WEBP => 'webp',
    ];

    public function __construct(
        private StorageInterface $storage,
        private LoggerInterface $logger,
    ) {
    }

    public function add(string $localPath, bool $limited = true): string
    {
        $size = @getimagesize($localPath);
        // The extension comes from the contents, never from the name the browser sent.
        $extension = $size === false ? null : self::EXTENSIONS[$size[2]] ?? null;
        if ($size === false || $extension === null) {
            throw new SmileyPictureException('The file is not a GIF, PNG, JPG or WebP picture.');
        }
        if ($limited && (max($size[0], $size[1]) > self::MAX_SIDE || filesize($localPath) > self::MAX_BYTES)) {
            throw new SmileyPictureException('The picture is too large for a smiley.');
        }

        // A name never used before: a browser may keep the picture for as long as it likes.
        $path = self::DIRECTORY . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        $this->storage->storeFile($path, $localPath);

        return $path;
    }

    public function url(string $path): string
    {
        return $this->storage->url($path);
    }

    public function delete(iterable $paths): void
    {
        foreach ($paths as $path) {
            try {
                $this->storage->delete($path);
            } catch (StorageException $exception) {
                $this->logger->warning('The picture of a smiley was not deleted.', ['path' => $path, 'exception' => $exception]);
            }
        }
    }
}
