<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The listings of the library show the articles as cards naming their sections, under the chips
 * of the listings with the current one marked.
 */
final class LibraryListingsTest extends FunctionalTestCase
{
    public function testTheTopNamesTheSectionOfEachArticle(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);
        Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Read a lot', 'text' => 'Body', 'premod' => 1, 'count_views' => 10]);

        $page = (string) $this->handleRequest('/library/top/')->getContent();

        self::assertStringContainsString('Read a lot', $page);
        self::assertStringContainsString('href="/library/prose/">Prose</a>', $page);
        self::assertMatchesRegularExpression('#<a class="site-chip" href="/library/top/" aria-current="page">#', $page);
    }

    public function testTheArticlesOfATagAreListed(): void
    {
        $article = Fixture::insert('library_texts', ['cat_id' => Fixture::insert('library_cats', ['name' => 'Prose']), 'name' => 'Tagged', 'text' => 'Body', 'premod' => 1]);
        Fixture::insert('library_tags', ['lib_text_id' => $article, 'tag_name' => 'autumn']);

        $page = (string) $this->handleRequest('/library/tags/?tag=autumn')->getContent();
        $none = $this->handleRequest('/library/tags/?tag=winter');

        self::assertStringContainsString('Tagged', $page);
        self::assertSame(200, $none->getStatusCode());
        self::assertStringContainsString('site-empty-state', (string) $none->getContent());
    }

    public function testAModeratorActsOnTheArticlesWaitingForModeration(): void
    {
        $article = Fixture::insert('library_texts', ['cat_id' => Fixture::insert('library_cats', ['name' => 'Prose']), 'name' => 'Waiting', 'text' => 'Body', 'premod' => 0]);

        $page = (string) $this->handleRequest('/library/premod', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

        self::assertStringContainsString('Waiting', $page);
        self::assertStringContainsString('action="/library/premod/' . $article . '/approve"', $page);
        self::assertStringContainsString('action="/library/article/' . $article . '/delete"', $page);
    }

    public function testASearchTooShortIsRefusedBeforeTheDatabase(): void
    {
        $page = (string) $this->handleRequest('/library/search/?search=abc')->getContent();

        self::assertStringContainsString('id="library-search-error"', $page);
    }
}
