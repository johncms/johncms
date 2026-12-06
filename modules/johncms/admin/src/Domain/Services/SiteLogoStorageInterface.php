<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Domain\Services;

use Johncms\Storage\StorageException;

/**
 * Where the logo of the site is kept.
 */
interface SiteLogoStorageInterface
{
    /**
     * @param callable(string): void $generate Writes the logo to the path it is given, in the
     *                                         format of the extension of that path.
     * @param string $extension The format of the logo: "png", or "gif" for one that animates.
     * @return string Path of the stored logo, to keep in the settings.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function store(callable $generate, string $extension): string;

    public function url(string $path): string;

    /**
     * Removes a logo stored before; a path it does not own is left alone.
     */
    public function delete(string $path): void;
}
