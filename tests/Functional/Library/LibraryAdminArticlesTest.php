<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The list of the articles in the panel: every one of them, searched by title or number and
 * narrowed to a section with those under it or to a status.
 */
final class LibraryAdminArticlesTest extends FunctionalTestCase
{
    public function testTheListIsNarrowedByEachFilter(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Programming', 'slug' => 'programming', 'dir' => 1]);
        $php = Fixture::insert('library_cats', ['name' => 'PHP', 'slug' => 'php', 'parent' => $folder]);
        $prose = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);
        $closures = $this->article('About closures', $php, published: true);
        $draft = $this->article('A draft', $php, published: false);
        $novel = $this->article('A novel', $prose, published: true);

        self::assertSame([$novel, $draft, $closures], $this->listed(''), 'The newest first.');
        self::assertSame([$closures], $this->listed('?q=closures'));
        self::assertSame([$novel], $this->listed('?q=' . $novel));
        self::assertSame([$draft, $closures], $this->listed('?section=' . $folder), 'A section with those under it.');
        self::assertSame([$draft], $this->listed('?status=awaiting'));
        self::assertSame([$closures], $this->listed('?status=published&section=' . $php));
        self::assertSame([], $this->listed('?section=' . ($prose + 1000)), 'A section that is gone shows nothing.');
    }

    public function testTheScriptIsAnsweredWithTheRegionsAlone(): void
    {
        $this->article('An article', Fixture::insert('library_cats', ['name' => 'Prose']), published: true);

        $fragment = (string) $this->handleRequest(
            '/admin/library/articles',
            cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()),
            server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
        )->getContent();

        self::assertStringContainsString('data-live-list-region="results"', $fragment);
        self::assertStringNotContainsString('<html', $fragment);
    }

    public function testTheArticleLeadsItsModeratorToThePanel(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);
        $article = $this->article('A novel', $section, published: true);
        $url = '/library/prose/a-novel-' . $article . '/';

        $moderator = (string) $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();
        $member = (string) $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::create()))->getContent();

        self::assertStringContainsString('href="/admin/library/articles/' . $article . '/edit"', $moderator);
        self::assertStringNotContainsString('/admin/library', $member);
    }

    /** @return list<int> The articles of the list in their order. */
    private function listed(string $query): array
    {
        $page = (string) $this->handleRequest('/admin/library/articles' . $query, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();
        preg_match_all('#admin-library-articles__title" href="/admin/library/articles/(\d+)/edit[^"]*"#', $page, $matches);

        return array_map('intval', $matches[1]);
    }

    private function article(string $name, int $section, bool $published): int
    {
        return Fixture::insert('library_texts', [
            'cat_id' => $section,
            'name'   => $name,
            'slug'   => 'a-novel',
            'text'   => 'Body',
            'premod' => $published ? 1 : 0,
            'time'   => 1700000000,
        ]);
    }
}
