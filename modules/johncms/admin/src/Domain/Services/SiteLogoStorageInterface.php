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
     * @param callable(string): void $generate Writes the logo, as a PNG, to the path it is given.
     * @return string Path of the stored logo, to keep in the settings.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function store(callable $generate): string;

    public function url(string $path): string;

    /**
     * Removes a logo stored before; a path it does not own is left alone.
     */
    public function delete(string $path): void;
}
