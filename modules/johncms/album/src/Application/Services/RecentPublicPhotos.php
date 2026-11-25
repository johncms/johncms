<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Cache\CacheInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;

final readonly class RecentPublicPhotos
{
    private const int PERIOD = 3 * 86400;
    private const string CACHE_KEY = 'album_menu_public_photos_3d';
    private const string CACHE_TAG = 'album_public_photos';

    public function __construct(
        private AlbumPhotoRepositoryInterface $photos,
        private CacheInterface $cache,
    ) {
    }

    public function count(): int
    {
        return $this->photos->countNewPublicSince(time() - self::PERIOD);
    }

    public function cachedCount(): int
    {
        return $this->cache->remember(self::CACHE_KEY, 600, $this->count(...), ['counters', self::CACHE_TAG]);
    }

    public function invalidate(): void
    {
        $this->cache->invalidateTags(self::CACHE_TAG);
    }
}
