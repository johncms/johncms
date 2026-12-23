<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Dom\HTMLDocument;
use Johncms\View\SiteIcon\SiteIconFile;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class SiteIconTest extends FunctionalTestCase
{
    // The settings are merged level by level, so an icon of the local site is taken away with a
    // null: an empty array would leave it in place.

    public function testTheManifestIsCalledAsTheSiteAndKeepsTheIconsOfTheTheme(): void
    {
        $manifest = $this->manifest(['copyright' => 'Rivers and lakes', 'site_short_name' => '', 'site_icon' => null]);

        self::assertSame(['Rivers and lakes', 'Rivers and lakes'], [$manifest['name'], $manifest['short_name']]);
        self::assertSame('standalone', $manifest['display']);
        self::assertSame(['any', 'any', 'maskable', 'maskable'], array_column($manifest['icons'], 'purpose'));
        foreach ($manifest['icons'] as $icon) {
            self::assertStringStartsWith('/themes/default/assets/images/', $icon['src']);
            self::assertFileExists(PUBLIC_PATH . ltrim($icon['src'], '/'));
        }
    }

    public function testTheManifestOffersTheIconsOfTheSite(): void
    {
        $manifest = $this->manifest(['site_short_name' => 'Rivers'] + $this->icon());

        self::assertSame('Rivers', $manifest['short_name']);
        self::assertSame(
            [
                ['/upload/site/icon-abc/icon-192.png', '192x192', 'any'],
                ['/upload/site/icon-abc/icon-512.png', '512x512', 'any'],
                ['/upload/site/icon-abc/maskable-192.png', '192x192', 'maskable'],
                ['/upload/site/icon-abc/maskable-512.png', '512x512', 'maskable'],
            ],
            array_map(static fn(array $icon): array => [$icon['src'], $icon['sizes'], $icon['purpose']], $manifest['icons'])
        );
    }

    public function testNoIconOfTheThemeIsNamedBesideTheOneOfTheSite(): void
    {
        foreach (['/forum/', '/admin/settings'] as $url) {
            $links = $this->iconLinks($url, $this->icon());

            self::assertSame('/upload/site/icon-abc.svg', $links[0], $url);
            self::assertCount(5, $links, $url);
            foreach ($links as $link) {
                self::assertStringStartsWith('/upload/site/', $link, $url);
            }
        }
    }

    public function testTheIconsOfTheThemeStayUntilTheSiteHasItsOwn(): void
    {
        $links = $this->iconLinks('/forum/', ['site_icon' => null, 'site_icon_svg_url' => '']);

        self::assertCount(6, $links);
        self::assertStringStartsWith('/themes/default/assets/images/', $links[0]);
    }

    /** @return array<string, mixed> */
    private function icon(): array
    {
        $urls = [];
        foreach (SiteIconFile::cases() as $file) {
            $urls[$file->value] = '/upload/site/icon-abc/' . $file->value . '.png';
        }

        return ['site_icon' => ['urls' => $urls], 'site_icon_svg_url' => '/upload/site/icon-abc.svg'];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function manifest(array $settings): array
    {
        $response = $this->withConfig(['johncms' => $settings], fn () => $this->handleRequest('/site.webmanifest', catch: false));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/manifest+json', $response->headers->get('Content-Type'));

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function iconLinks(string $url, array $settings): array
    {
        $response = $this->withConfig(
            ['johncms' => $settings],
            fn () => $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))
        );
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        self::assertSame('/site.webmanifest', $page->querySelector('link[rel="manifest"]')?->getAttribute('href'));

        $links = [];
        foreach ($page->querySelectorAll('link[rel~="icon"], link[rel="apple-touch-icon"], link[rel="mask-icon"]') as $link) {
            $links[] = (string) $link->getAttribute('href');
        }

        return $links;
    }
}
