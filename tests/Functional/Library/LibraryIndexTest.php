<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Johncms\Modules\Library\Application\Services\LibraryPermissions;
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

    public function testAModeratorIsLedToThePanel(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'First', 'slug' => 'first']);
        $this->article($section, published: false);
        $supervisor = FunctionalUserFactory::createSupervisor();

        $page = (string) $this->handleRequest('/library/', cookies: $this->actingAs($supervisor))->getContent();
        self::assertStringContainsString('href="/admin/library"', $page);
        self::assertStringNotContainsString('/library/section/', $page);
        self::assertMatchesRegularExpression('#href="/library/premod">.*?<span class="site-chip__count">1</span>#s', $page);

        $shelf = (string) $this->handleRequest('/library/first/', cookies: $this->actingAs($supervisor))->getContent();
        self::assertStringContainsString('href="/admin/library/sections/' . $section . '/edit"', $shelf);

        $outsider = FunctionalUserFactory::createWithPermissions([LibraryPermissions::VIEW, LibraryPermissions::MODERATE]);
        self::assertStringNotContainsString(
            'href="/admin/library',
            (string) $this->handleRequest('/library/first/', cookies: $this->actingAs($outsider))->getContent(),
            'Only those the panel lets in are led there.'
        );
    }

    private function article(int $section, bool $published): void
    {
        Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => $published ? 1 : 0]);
    }
}
