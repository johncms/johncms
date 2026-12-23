<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Domain\Services;

use Johncms\Storage\StorageException;
use Johncms\View\SiteIcon\SiteIconFile;

/**
 * Where the icon of the site is kept: a directory with a picture of every size, and the SVG.
 */
interface SiteIconStorageInterface
{
    /**
     * Stores every picture of SiteIconFile, or none of them.
     *
     * @param callable(SiteIconFile, string): void $generate Writes one picture to the path given.
     * @return string Path of the directory, to keep in the settings.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function storeSet(callable $generate): string;

    /** @return array<string, string> Address of every picture, keyed by the value of SiteIconFile. */
    public function urls(string $directory): array;

    /**
     * @return string Path of the stored file, to keep in the settings.
     * @throws StorageException
     */
    public function storeSvg(string $svg): string;

    public function url(string $path): string;

    /** Removes a set stored before; a path it does not own is left alone. */
    public function deleteSet(string $directory): void;

    /** Removes an SVG stored before; a path it does not own is left alone. */
    public function deleteSvg(string $path): void;
}
