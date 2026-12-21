<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Infrastructure\Storage;

use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;

/**
 * The cover of an article, kept in three sizes under one directory per size.
 *
 * The sizes are an enum rather than three strings, because the four places that used to build
 * these paths each spelled the directory names out again — and one of them checked `small` to
 * decide whether to delete `big` and `orig`.
 */
final readonly class LibraryCoverStorage implements ArticleCoversInterface
{
    private const int BIG_WIDTH = 240;

    private const int SMALL_WIDTH = 32;

    public function __construct(
        private StorageInterface $storage,
        private ImageProcessorInterface $images,
    ) {
    }

    public function exists(int $articleId, LibraryCoverSize $size): bool
    {
        return $this->storage->exists($this->path($articleId, $size));
    }

    public function url(int $articleId, LibraryCoverSize $size): string
    {
        return $this->storage->url($this->path($articleId, $size));
    }

    /**
     * The cover the page of an article shows, the big one; empty when the article has none. The
     * address is the one the storage hands out: a path of the site or a URL.
     */
    public function pageCoverUrl(int $articleId): string
    {
        return $this->exists($articleId, LibraryCoverSize::Big) ? $this->url($articleId, LibraryCoverSize::Big) : '';
    }

    /**
     * @throws StorageException
     */
    public function read(int $articleId, LibraryCoverSize $size): string
    {
        return $this->storage->read($this->path($articleId, $size));
    }

    /**
     * @param callable(string): void $generate Writes the picture to the path it is given.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function store(int $articleId, LibraryCoverSize $size, callable $generate): void
    {
        $this->storage->storeGenerated($this->path($articleId, $size), $generate);
    }

    /**
     * The original keeps its size and is only re-encoded to PNG; the two smaller copies are scaled
     * by width, with the height following from the proportions of the picture.
     */
    public function replace(int $articleId, string $path): void
    {
        $this->store($articleId, LibraryCoverSize::Original, function (string $target) use ($path): void {
            $this->images->saveConverted($path, $target);
        });
        $this->store($articleId, LibraryCoverSize::Big, function (string $target) use ($path): void {
            $this->images->saveScaledDown($path, $target, self::BIG_WIDTH);
        });
        $this->store($articleId, LibraryCoverSize::Small, function (string $target) use ($path): void {
            $this->images->saveScaledDown($path, $target, self::SMALL_WIDTH);
        });
    }

    /**
     * Remove every size of the cover.
     */
    public function delete(int $articleId): void
    {
        foreach (LibraryCoverSize::cases() as $size) {
            $this->storage->delete($this->path($articleId, $size));
        }
    }

    public function path(int $articleId, LibraryCoverSize $size): string
    {
        return 'library/images/' . $size->value . '/' . $articleId . '.png';
    }
}
