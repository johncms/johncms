<?php

declare(strict_types=1);

namespace Johncms\Sitemap;

/**
 * What the administrator changed in the sitemap, from the configuration (johncms.sitemap).
 */
final readonly class SitemapSettings
{
    /**
     * Addresses to leave out: a path of the site or a full URL, `*` standing for any characters.
     *
     * @return list<string>
     */
    public function excluded(): array
    {
        return $this->addresses('excluded');
    }

    /**
     * Addresses no module knows about, a static page for example: a path of the site or a full URL.
     *
     * @return list<string>
     */
    public function additional(): array
    {
        return $this->addresses('additional');
    }

    /** @return list<string> */
    private function addresses(string $key): array
    {
        $config = config('johncms.sitemap', []);

        return array_values(array_filter((array) ($config[$key] ?? []), is_string(...)));
    }
}
