<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A section of articles: its published articles as cards with their scores, and what the visitor
 * may do there.
 */
final class LibrarySectionPageTest extends FunctionalTestCase
{
    public function testTheCardsShowThePublishedArticlesWithTheirScores(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'shelf']);
        $rated = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Rated', 'slug' => 'rated', 'announce' => 'What it is about', 'text' => 'Body', 'premod' => 1]);
        Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Waiting', 'text' => 'Body', 'premod' => 0]);
        Fixture::insert('cms_library_rating', ['st_id' => $rated, 'user_id' => 1, 'point' => 5]);
        Fixture::insert('cms_library_rating', ['st_id' => $rated, 'user_id' => 2, 'point' => 4]);

        $page = (string) $this->handleRequest('/library/shelf/')->getContent();

        self::assertStringContainsString('href="/library/shelf/rated-' . $rated . '/">Rated</a>', $page);
        self::assertStringContainsString('What it is about', $page);
        self::assertSame(4, substr_count($page, 'site-lib-stars__star--full'));
        self::assertSame(1, substr_count($page, 'site-lib-stars__star--half'));
        self::assertStringNotContainsString('Waiting', $page);
    }

    public function testAMemberWritesOnlyInASectionOpenToMembers(): void
    {
        $open = Fixture::insert('library_cats', ['name' => 'Open', 'slug' => 'open', 'user_add' => 1]);
        Fixture::insert('library_cats', ['name' => 'Closed', 'slug' => 'closed']);
        $member = FunctionalUserFactory::create();

        $openPage = (string) $this->handleRequest('/library/open/', cookies: $this->actingAs($member))->getContent();
        $closedPage = (string) $this->handleRequest('/library/closed/', cookies: $this->actingAs($member))->getContent();
        $guestPage = (string) $this->handleRequest('/library/closed/')->getContent();

        self::assertStringContainsString('href="/library/article/create?id=' . $open . '"', $openPage);
        self::assertStringNotContainsString('/library/article/create', $closedPage);
        self::assertStringContainsString('site-library__note', $closedPage);
        self::assertStringNotContainsString('site-library__note', $guestPage);
        self::assertStringNotContainsString('/delete"', $openPage);
    }

    public function testAModeratorWritesInThePanelEvenIntoAClosedSection(): void
    {
        $closed = Fixture::insert('library_cats', ['name' => 'Closed', 'slug' => 'closed']);

        $page = (string) $this->handleRequest('/library/closed/', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

        self::assertStringContainsString('href="/admin/library/articles/new?section=' . $closed . '"', $page);
        self::assertStringNotContainsString('/library/article/create', $page);
    }
}
