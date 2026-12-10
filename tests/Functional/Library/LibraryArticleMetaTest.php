<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Dom\HTMLDocument;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * An article is described by the start of its text, then by its announcement, then by its name.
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

    private function article(string $text, string $announce): int
    {
        $section = Fixture::insert('library_cats', ['name' => 'Lessons', 'slug' => 'lessons']);

        return Fixture::insert('library_texts', [
            'cat_id'   => $section,
            'name'     => 'Arrays',
            'slug'     => 'arrays',
            'announce' => $announce,
            'text'     => $text,
            'premod'   => 1,
        ]);
    }

    private function description(int $article): string
    {
        $url = (string) $this->container()->get(LibraryArticlePathService::class)->getArticleUrlById($article);
        $response = $this->handleRequest($url);
        self::assertSame(200, $response->getStatusCode(), $url);

        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        return (string) $page->querySelector('meta[name="description"]')?->getAttribute('content');
    }
}
