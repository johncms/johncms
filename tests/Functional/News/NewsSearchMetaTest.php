<?php

declare(strict_types=1);

namespace Tests\Functional\News;

use Dom\HTMLDocument;
use Johncms\Modules\Collections\Application\Services\CollectionDeclarationsSynchronizer;
use Tests\Functional\FunctionalTestCase;

/**
 * The articles of a tag are a page of their own, named by the tag; a text search stays out of the
 * index and names the form alone.
 */
final class NewsSearchMetaTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(CollectionDeclarationsSynchronizer::class)->synchronize();
    }

    public function testATagKeepsTheTagInItsAddressAndTitle(): void
    {
        $page = $this->page('/news/search_tags/?tag=php&utm_source=campaign');

        self::assertStringEndsWith('/news/search_tags/?tag=php', $this->canonical($page));
        self::assertStringStartsWith('php — ' . d__('news', 'Search by tags'), (string) $page->querySelector('title')?->textContent);
        self::assertNull($page->querySelector('meta[name="robots"]'));
    }

    public function testATextSearchStaysOutOfTheIndex(): void
    {
        $page = $this->page('/news/search/?query=release');

        self::assertStringEndsWith('/news/search/', $this->canonical($page));
        self::assertSame('noindex,follow', $page->querySelector('meta[name="robots"]')?->getAttribute('content'));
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
