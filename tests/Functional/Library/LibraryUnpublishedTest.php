<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Sitemap\LibraryUrlsProvider;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An article waiting for a moderator, or hidden by one, stays out of everything a reader opens.
 */
final class LibraryUnpublishedTest extends FunctionalTestCase
{
    /** @return iterable<string, array{array<string, int>}> */
    public static function states(): iterable
    {
        yield 'waiting for a moderator' => [['premod' => 0, 'active' => 1]];
        yield 'hidden by a moderator' => [['premod' => 1, 'active' => 0]];
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testTheListingsLeaveTheArticleOut(array $state): void
    {
        [$section] = $this->article($state);

        foreach (['/library/shelf/', '/library/top/', '/library/top/?sort=rating', '/library/top/?sort=comm', '/library/new/', '/library/tags/?tag=secret'] as $url) {
            self::assertStringNotContainsString('Hidden draft', (string) $this->handleRequest($url)->getContent(), $url);
        }

        $articles = di(LibraryTextRepositoryInterface::class);
        self::assertSame(0, $articles->countNew());
        self::assertSame([0], $articles->countAddedByDay(time() - 3600, 1));
        self::assertSame(0, di(LibrarySectionTreeReader::class)->read()->articleCount($section));

        $addresses = '';
        foreach (di(LibraryUrlsProvider::class)->getEntries('https://example.com') as $entry) {
            $addresses .= $entry->loc . "\n";
        }
        self::assertStringContainsString('/library/shelf/', $addresses);
        self::assertStringNotContainsString('hidden-draft', $addresses);
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testOnlyAModeratorOpensTheArticle(array $state): void
    {
        [, $article] = $this->article($state);
        $reader = FunctionalUserFactory::create();
        $moderator = FunctionalUserFactory::createSupervisor();
        $urls = [
            '/library/shelf/hidden-draft-' . $article . '/',
            '/library/article/' . $article . '/download/txt',
            '/library/article/' . $article . '/download/fb2',
        ];

        foreach ($urls as $url) {
            self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest($url)->getStatusCode(), $url);
            self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest($url, cookies: $this->actingAs($reader))->getStatusCode(), $url);
            self::assertSame(Response::HTTP_OK, $this->handleRequest($url, cookies: $this->actingAs($moderator))->getStatusCode(), $url);
        }

        self::assertSame(Response::HTTP_NOT_FOUND, $this->postForm('/library/article/' . $article . '/vote', ['vote' => '1'], $reader)->getStatusCode());
        self::assertSame(5, (int) Capsule::table('cms_library_rating')->where('st_id', $article)->max('point'));
        self::assertSame(1, Capsule::table('cms_library_rating')->where('st_id', $article)->count());
        self::assertSame([$article], di(LibraryTextRepositoryInterface::class)->getUnpublishedIds(), 'Its comments are kept out of the feeds by this.');
        self::assertNull(di(LibraryCommentSubject::class)->find($article));
    }

    /**
     * @param array<string, int> $state
     * @return array{int, int} The section and the article.
     */
    private function article(array $state): array
    {
        $section = Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'shelf']);
        $article = Fixture::insert('library_texts', $state + [
            'cat_id'      => $section,
            'name'        => 'Hidden draft',
            'slug'        => 'hidden-draft',
            'text'        => 'Body',
            'count_views' => 50,
            'comm_count'  => 5,
            'time'        => time(),
        ]);
        Fixture::insert('library_tags', ['lib_text_id' => $article, 'tag_name' => 'secret']);
        Fixture::insert('cms_library_rating', ['st_id' => $article, 'user_id' => 1, 'point' => 5]);

        return [$section, $article];
    }
}
