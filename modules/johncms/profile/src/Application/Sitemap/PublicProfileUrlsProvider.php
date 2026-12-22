<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Sitemap;

use Johncms\Sitemap\SitemapUrlEntry;
use Johncms\Sitemap\SitemapUrlProviderInterface;
use Johncms\Users\PublicProfiles;
use Johncms\View\Profile\PublicProfileProviderInterface;

/**
 * The cards of the members who wrote something a guest may read. The other cards are kept out of
 * the search index, so the sitemap does not name them.
 */
final readonly class PublicProfileUrlsProvider implements SitemapUrlProviderInterface
{
    private const int CHUNK = 500;

    /** @param iterable<PublicProfileProviderInterface> $providers */
    public function __construct(
        private PublicProfiles $publicProfiles,
        private iterable $providers,
    ) {
    }

    public function groupName(): string
    {
        return 'profiles';
    }

    public function getEntries(string $homeUrl): iterable
    {
        if (! $this->publicProfiles->enabled()) {
            return;
        }

        $authors = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->publicAuthorIds() as $userId) {
                $authors[$userId] = $userId;
            }
        }
        ksort($authors);

        foreach (array_chunk($authors, self::CHUNK) as $chunk) {
            $this->publicProfiles->preload($chunk);
            foreach ($chunk as $userId) {
                if ($this->publicProfiles->isOpen($userId)) {
                    yield new SitemapUrlEntry($homeUrl . '/profile/' . $userId . '/');
                }
            }
        }
    }
}
