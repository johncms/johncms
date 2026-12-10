<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Dom\HTMLDocument;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An article is described by the start of its text, then by its announcement, then by its name,
 * and to search engines as an Article once it is published.
 */
final class LibraryArticleMetaTest extends FunctionalTestCase
{
    public function testAnArticleIsDescribedByTheStartOfItsText(): void
    {
        $article = $this->article(
            text: '<p>Arrays hold values.</p><pre><code>$a = [];</code></pre><p>Keys may be strings.</p>',
            announce: 'About arrays',
        );

        self::assertSame('Arrays hold values. Keys may be strings.', $this->description($article));
    }

    public function testATextOfNothingButVideoGivesTheAnnouncement(): void
    {
        $article = $this->article(text: '<oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed>', announce: 'A lesson on video');

        self::assertSame('A lesson on video', $this->description($article));
    }

    public function testWithoutAnAnnouncementTheNameIsLeft(): void
    {
        $article = $this->article(text: '<pre><code>echo 1;</code></pre>', announce: '');

        self::assertSame('Arrays', $this->description($article));
    }

    public function testAPublishedArticleIsAnArticleOfSchemaOrg(): void
    {
        $article = $this->article(text: '<p>Arrays hold values.</p>', announce: '');

        $page = $this->page($article);
        $node = $this->node($page);
        $url = (string) $this->container()->get(LibraryArticlePathService::class)->getArticleUrlById($article);

        self::assertSame('article', $page->querySelector('meta[property="og:type"]')?->getAttribute('content'));
        self::assertNotNull($node);
        self::assertSame('Arrays', $node['headline']);
        self::assertSame('Arrays hold values.', $node['description']);
        self::assertSame(['@type' => 'Person', 'name' => 'Writer'], $node['author']);
        self::assertStringEndsWith($url, $node['url']);
        self::assertSame($page->querySelector('link[rel="canonical"]')?->getAttribute('href'), $node['url']);
    }

    public function testAnArticleWaitingForModerationIsNotDescribed(): void
    {
        $article = $this->article(text: '<p>Arrays hold values.</p>', announce: '', published: false);
        $moderator = FunctionalUserFactory::createSupervisor();

        $url = (string) $this->container()->get(LibraryArticlePathService::class)->getArticleUrlById($article);
        $page = HTMLDocument::createFromString((string) $this->handleRequest($url, cookies: $this->actingAs($moderator))->getContent(), LIBXML_NOERROR);

        self::assertNull($this->node($page));
    }

    /** A missing article is titled as the 404 page, not as one more page of the library. */
    public function testAMissingArticleIsTitledAsAMissingPage(): void
    {
        $response = $this->handleRequest('/library/lessons/missing-99999999/');

        self::assertSame(404, $response->getStatusCode());
        self::assertMatchesRegularExpression('~<title>[^<]*404~u', (string) $response->getContent());
    }

    private function article(string $text, string $announce, bool $published = true): int
    {
        $section = Fixture::insert('library_cats', ['name' => 'Lessons', 'slug' => 'lessons']);

        return Fixture::insert('library_texts', [
            'cat_id'   => $section,
            'name'     => 'Arrays',
            'slug'     => 'arrays',
            'announce' => $announce,
            'text'     => $text,
            'uploader' => 'Writer',
            'time'     => time(),
            'premod'   => $published ? 1 : 0,
        ]);
    }

    private function description(int $article): string
    {
        return (string) $this->page($article)->querySelector('meta[name="description"]')?->getAttribute('content');
    }

    private function page(int $article): HTMLDocument
    {
        $url = (string) $this->container()->get(LibraryArticlePathService::class)->getArticleUrlById($article);
        $response = $this->handleRequest($url);
        self::assertSame(200, $response->getStatusCode(), $url);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    /** @return array<string, mixed>|null */
    private function node(HTMLDocument $page): ?array
    {
        $script = $page->querySelector('script[type="application/ld+json"]');
        if ($script === null) {
            return null;
        }

        foreach (json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'] as $node) {
            if ($node['@type'] === 'Article') {
                return $node;
            }
        }

        return null;
    }
}
