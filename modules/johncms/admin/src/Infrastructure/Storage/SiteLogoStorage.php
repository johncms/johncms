<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Infrastructure\Storage;

use InvalidArgumentException;
use Johncms\Modules\Admin\Domain\Services\SiteLogoStorageInterface;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Psr\Log\LoggerInterface;

/**
 * The logo of the site and the picture of its link previews on the default disk.
 * Neither is registered in the files table: the settings keep the path and the address, so
 * showing one costs the page no query, and the web server hands it out like any static file.
 *
 * Every upload gets a name of its own, so a browser never keeps showing the previous picture.
 */
final readonly class SiteLogoStorage implements SiteLogoStorageInterface
{
    private const string DIRECTORY = 'site/';

    private const array EXTENSIONS = ['png', 'jpg', 'gif'];

    public function __construct(
        private StorageInterface $storage,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param callable(string): void $generate Writes the logo to the path it is given, in the
     *                                         format of the extension of that path.
     * @param string $extension The format of the picture: "png", "jpg", or "gif" for one that animates.
     * @param string $name What the picture is, the beginning of the name of its file.
     * @return string Path of the stored logo on the disk.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function store(callable $generate, string $extension, string $name = 'logo'): string
    {
        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new InvalidArgumentException(sprintf('A picture of the site is stored as PNG, JPEG or GIF, not as "%s".', $extension));
        }

        $path = self::DIRECTORY . $name . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
        $this->storage->storeGenerated($path, $generate);

        return $path;
    }

    public function url(string $path): string
    {
        return $this->storage->url($path);
    }

    /**
     * Removes a logo stored before. A path outside the directory of the logo is left alone,
     * since it comes from the settings file an administrator may edit by hand.
     */
    public function delete(string $path): void
    {
        if (! str_starts_with($path, self::DIRECTORY) || str_contains($path, '..')) {
            return;
        }

        try {
            $this->storage->delete($path);
        } catch (StorageException $exception) {
            // A logo nobody points at only costs bytes, and the settings are already saved.
            $this->logger->error(sprintf('The previous logo "%s" could not be deleted.', $path), ['exception' => $exception]);
        }
    }
}
