<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * Each public page of the library names one address of its own: the path with its slash, the
 * parameters that pick the content and nothing else.
 */
final class LibraryCanonicalTest extends FunctionalTestCase
{
    public function testTheListingsNameTheirPathWithTheSlash(): void
    {
        self::assertStringEndsWith('/library/', $this->canonical('/library/?utm_source=campaign'));
        self::assertStringEndsWith('/library/new/', $this->canonical('/library/new/?utm_source=campaign'));
        self::assertStringEndsWith('/library/latest-comments/', $this->canonical('/library/latest-comments/?utm_source=campaign'));
    }

    public function testTheTopKeepsOnlyASortOtherThanTheDefault(): void
    {
        self::assertStringEndsWith('/library/top/', $this->canonical('/library/top/?sort=read&utm_source=campaign'));
        self::assertStringEndsWith('/library/top/', $this->canonical('/library/top/?sort=unknown'));
        self::assertStringEndsWith('/library/top/?sort=rating', $this->canonical('/library/top/?sort=rating'));
    }

    public function testATagKeepsTheTagAndThePage(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);
        for ($index = 1; $index <= 11; $index++) {
            $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Tagged ' . $index, 'text' => 'Body', 'premod' => 1]);
            Fixture::insert('library_tags', ['lib_text_id' => $article, 'tag_name' => 'autumn']);
        }

        self::assertStringEndsWith('/library/tags/?tag=autumn', $this->canonical('/library/tags/?tag=autumn&utm_source=campaign'));
        self::assertStringEndsWith('/library/tags/?tag=autumn&page=2', $this->canonical('/library/tags/?page=2&tag=autumn'));
    }

    public function testTheSearchFormStaysOutOfTheIndex(): void
    {
        // The full-text search itself needs MySQL; a query it refuses shows the form alone.
        foreach (['/library/search/?utm_source=campaign', '/library/search/?search=a&t=1'] as $uri) {
            $form = $this->page($uri);
            self::assertSame('noindex,follow', $form->querySelector('meta[name="robots"]')?->getAttribute('content'), $uri);
            self::assertStringEndsWith('/library/search/', (string) $form->querySelector('link[rel="canonical"]')?->getAttribute('href'), $uri);
        }
    }

    public function testASectionKeepsItsPage(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);
        for ($index = 1; $index <= 11; $index++) {
            Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Story ' . $index, 'text' => 'Body', 'premod' => 1]);
        }

        self::assertStringEndsWith('/library/prose/', $this->canonical('/library/prose/?utm_source=campaign'));
        self::assertStringEndsWith('/library/prose/?page=2', $this->canonical('/library/prose/?page=2&utm_source=campaign'));
    }

    private function canonical(string $uri): string
    {
        return (string) $this->page($uri)->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }

    private function page(string $uri): HTMLDocument
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
