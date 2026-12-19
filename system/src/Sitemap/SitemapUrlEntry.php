<?php

declare(strict_types=1);

namespace Johncms\Sitemap;

final readonly class SitemapUrlEntry
{
    /**
     * @param array<string, string> $alternates The translations of the page, each at an address of
     *                                          its own, by hreflang (`uk`, `x-default`). The page
     *                                          itself is one of them: every translation lists the
     *                                          same set, or a search engine ignores the pair.
     */
    public function __construct(
        public string $loc,
        public ?string $lastmod = null,
        public array $alternates = [],
    ) {
    }
}
