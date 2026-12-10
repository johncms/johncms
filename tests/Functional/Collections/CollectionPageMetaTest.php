<?php

declare(strict_types=1);

namespace Tests\Functional\Collections;

use Dom\HTMLDocument;
use Johncms\Modules\Collections\Application\Services\CollectionCodeCacheInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * A public collection names one address for each of its pages, a level with its closing slash as
 * its sitemap and its links do, and titles its root by its name once.
 */
final class CollectionPageMetaTest extends FunctionalTestCase
{
    private int $collection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->collection = Fixture::insert('collections', ['code' => 'legal', 'name' => 'Legal', 'active' => 1, 'public' => 1]);
        $this->container()->get(CollectionCodeCacheInterface::class)->invalidate();
    }

    protected function tearDown(): void
    {
        $this->container()->get(CollectionCodeCacheInterface::class)->invalidate();
        parent::tearDown();
    }

    public function testTheRootIsTitledByTheNameOnceAndNamesItsAddress(): void
    {
        $this->item('terms', null);

        $page = $this->page('/legal/?utm_source=campaign');

        self::assertStringStartsWith('Legal |', (string) $page->querySelector('title')?->textContent);
        self::assertStringEndsWith('/legal/', $this->canonical($page));
    }

    public function testASectionAndAnItemNameTheirAddresses(): void
    {
        $section = Fixture::insert('collection_sections', ['collection_id' => $this->collection, 'code' => 'policies', 'name' => 'Policies', 'active' => 1]);
        $this->item('cookies', $section);

        $listing = $this->page('/legal/policies/?utm_source=campaign');
        self::assertStringStartsWith('Policies — Legal |', (string) $listing->querySelector('title')?->textContent);
        self::assertStringEndsWith('/legal/policies/', $this->canonical($listing));
        self::assertNotNull($this->page('/legal/')->querySelector('a[href="/legal/policies/"]'), 'A link to a section ends with the slash.');

        self::assertStringEndsWith('/legal/policies/cookies.html', $this->canonical($this->page('/legal/policies/cookies.html?utm_source=campaign')));
    }

    private function item(string $code, ?int $section): void
    {
        Fixture::insert('collection_items', [
            'collection_id' => $this->collection,
            'section_id'    => $section,
            'code'          => $code,
            'name'          => ucfirst($code),
            'active'        => true,
            'created_at'    => '2001-01-01 00:00:00',
            'updated_at'    => '2001-01-01 00:00:00',
        ]);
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
