<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The top of the library: its sections as cards, what each holds, and what the visitor may do.
 */
final class LibraryIndexTest extends FunctionalTestCase
{
    public function testTheCardsCountThePublishedArticlesUnderEachSection(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Programming', 'slug' => 'programming', 'dir' => 1]);
        $php = Fixture::insert('library_cats', ['name' => 'PHP', 'slug' => 'php', 'parent' => $folder]);
        $this->article($php, published: true);
        $this->article($php, published: true);
        $this->article($php, published: false);

        $page = (string) $this->handleRequest('/library/')->getContent();

        self::assertMatchesRegularExpression('#href="/library/programming/">Programming</a>\s*<span class="site-lib-section__count"[^>]*>2</span>#', $page);
        self::assertStringContainsString('1 раздел ·', $page);
        self::assertStringContainsString('2 статьи', $page);
    }

    public function testAMemberSeesWhereTheyMayWrite(): void
    {
        $open = Fixture::insert('library_cats', ['name' => 'Open', 'slug' => 'open', 'user_add' => 1]);
        Fixture::insert('library_cats', ['name' => 'Closed', 'slug' => 'closed']);

        $member = (string) $this->handleRequest('/library/', cookies: $this->actingAs(FunctionalUserFactory::create()))->getContent();
        $guest = (string) $this->handleRequest('/library/')->getContent();

        self::assertSame(1, substr_count($member, 'site-lib-section__pill'));
        self::assertStringContainsString('href="/library/article/create?id=' . $open . '"', $member);
        self::assertStringNotContainsString('site-lib-section__pill', $guest);
        self::assertStringNotContainsString('/library/premod', $member);
    }

    public function testAModeratorManagesTheSections(): void
    {
        Fixture::insert('library_cats', ['name' => 'First']);
        Fixture::insert('library_cats', ['name' => 'Second']);
        $this->article(Fixture::insert('library_cats', ['name' => 'Third']), published: false);

        $page = (string) $this->handleRequest('/library/', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

        // Every section has both buttons; the first cannot go up and the last cannot go down.
        self::assertSame(3, substr_count($page, 'name="direction" value="up"'));
        self::assertSame(3, substr_count($page, 'name="direction" value="down"'));
        self::assertSame(1, preg_match_all('#value="up">\s*<button[^>]* disabled>#', $page));
        self::assertSame(1, preg_match_all('#value="down">\s*<button[^>]* disabled>#', $page));
        self::assertStringContainsString('href="/library/section/create"', $page);
        self::assertMatchesRegularExpression('#href="/library/premod">.*?<span class="site-chip__count">1</span>#s', $page);
    }

    private function article(int $section, bool $published): void
    {
        Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => $published ? 1 : 0]);
    }
}
