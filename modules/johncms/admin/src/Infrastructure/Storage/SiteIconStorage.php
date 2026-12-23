<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Infrastructure\Storage;

use Johncms\Modules\Admin\Domain\Services\SiteIconStorageInterface;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Johncms\View\SiteIcon\SiteIconFile;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The icon of the site on the default disk, kept out of the files table for the reasons
 * SiteLogoStorage gives. Every upload gets names of its own: a browser caches an icon for long.
 */
final readonly class SiteIconStorage implements SiteIconStorageInterface
{
    private const string PREFIX = 'site/icon-';

    public function __construct(
        private StorageInterface $storage,
        private LoggerInterface $logger,
    ) {
    }

    public function storeSet(callable $generate): string
    {
        $directory = self::PREFIX . bin2hex(random_bytes(6));

        try {
            foreach (SiteIconFile::cases() as $file) {
                $this->storage->storeGenerated(
                    $this->file($directory, $file),
                    static fn(string $target) => $generate($file, $target)
                );
            }
        } catch (Throwable $exception) {
            $this->deleteSet($directory);
            throw $exception;
        }

        return $directory;
    }

    public function urls(string $directory): array
    {
        $urls = [];
        foreach (SiteIconFile::cases() as $file) {
            $urls[$file->value] = $this->storage->url($this->file($directory, $file));
        }

        return $urls;
    }

    public function storeSvg(string $svg): string
    {
        $path = self::PREFIX . bin2hex(random_bytes(6)) . '.svg';
        $this->storage->store($path, $svg);

        return $path;
    }

    public function url(string $path): string
    {
        return $this->storage->url($path);
    }

    public function deleteSet(string $directory): void
    {
        // The path comes from the settings file, which an administrator may edit by hand.
        if (preg_match('#^' . self::PREFIX . '[0-9a-f]+$#D', $directory) === 1) {
            $this->attempt($directory, fn() => $this->storage->deleteDirectory($directory));
        }
    }

    public function deleteSvg(string $path): void
    {
        if (preg_match('#^' . self::PREFIX . '[0-9a-f]+\.svg$#D', $path) === 1) {
            $this->attempt($path, fn() => $this->storage->delete($path));
        }
    }

    /** @param callable(): void $delete */
    private function attempt(string $path, callable $delete): void
    {
        try {
            $delete();
        } catch (StorageException $exception) {
            // An icon nobody points at only costs bytes, and the settings are already saved.
            $this->logger->error(sprintf('The icon "%s" could not be deleted.', $path), ['exception' => $exception]);
        }
    }

    private function file(string $directory, SiteIconFile $file): string
    {
        return $directory . '/' . $file->value . '.png';
    }
}
