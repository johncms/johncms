<?php

declare(strict_types=1);

namespace Tests\Functional\Seo;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;

/**
 * A page meant to be shared, the one with a canonical address, gets the tags of a link preview;
 * the home page describes the site to search engines.
 */
final class OpenGraphTest extends FunctionalTestCase
{
    public function testAPageWithACanonicalAddressGetsAPreview(): void
    {
        $page = $this->page('/library/');

        self::assertSame($this->canonical($page), $this->property($page, 'og:url'));
        self::assertSame('website', $this->property($page, 'og:type'));
        self::assertNotSame('', $this->property($page, 'og:title'));
        self::assertStringStartsWith('http', $this->property($page, 'og:image'));
    }

    public function testAPageWithoutACanonicalAddressGetsNone(): void
    {
        $page = $this->page('/login');

        self::assertSame('', $this->canonical($page));
        self::assertNull($page->querySelector('meta[property^="og:"]'));
    }

    public function testThePictureSetForPreviewsIsAWideCard(): void
    {
        $page = $this->withConfig(['johncms' => ['og_image' => '/upload/preview.png']], fn() => $this->page('/library/'));

        self::assertStringEndsWith('/upload/preview.png', $this->property($page, 'og:image'));
        self::assertSame('summary_large_image', (string) $page->querySelector('meta[name="twitter:card"]')?->getAttribute('content'));
    }

    public function testTheHomePageDescribesTheSite(): void
    {
        $page = $this->withConfig(['johncms' => ['copyright' => 'Example site']], fn() => $this->page('/'));

        $script = $page->querySelector('script[type="application/ld+json"]');
        self::assertNotNull($script);
        $graph = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $types = array_column($graph, '@type');
        self::assertSame(['Organization', 'WebSite'], $types);
        self::assertSame('Example site', $graph[1]['name']);
        self::assertSame($this->canonical($page), $graph[1]['url']);
        self::assertSame($graph[0]['@id'], $graph[1]['publisher']['@id']);
    }

    public function testAPageInsideTheSiteNamesItsBreadcrumbs(): void
    {
        $page = $this->page('/library/');

        $script = $page->querySelector('script[type="application/ld+json"]');
        self::assertNotNull($script);
        $graph = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
        self::assertSame('BreadcrumbList', $graph[0]['@type']);
        self::assertSame($this->canonical($page), end($graph[0]['itemListElement'])['item']);
        self::assertNull($page->querySelector('[typeof="BreadcrumbList"]'), 'The chain is described once, in JSON-LD.');
    }

    private function property(HTMLDocument $page, string $property): string
    {
        return (string) $page->querySelector('meta[property="' . $property . '"]')?->getAttribute('content');
    }

    private function canonical(HTMLDocument $page): string
    {
        return (string) $page->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }

    private function page(string $uri): HTMLDocument
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
