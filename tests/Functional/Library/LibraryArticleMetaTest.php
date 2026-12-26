<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Dom\HTMLDocument;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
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

    public function testTheTagsWrittenForAnArticleLeaveItsHeadingAndStructuredDataAlone(): void
    {
        $article = $this->article(text: '<p>Arrays hold values.</p>', announce: '');
        LibraryText::query()->whereKey($article)->update(['meta_title' => 'Learn arrays', 'meta_description' => 'A lesson on "arrays"']);

        $page = $this->page($article);

        self::assertStringStartsWith('Learn arrays | ', $this->text($page, 'title'));
        self::assertSame('Arrays', $this->text($page, 'h1'));
        self::assertSame('A lesson on "arrays"', $this->description($article));
        self::assertSame('Learn arrays', $page->querySelector('meta[property="og:title"]')?->getAttribute('content'));
        $node = $this->node($page);
        self::assertSame('Arrays', $node['headline'] ?? null);
        self::assertSame('Arrays hold values.', $node['description'] ?? null);
    }

    public function testASectionAndTheMainPageTakeTheirTags(): void
    {
        $this->article(text: 'Body', announce: '');
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'slug' => 'folder', 'dir' => 1]);

        foreach (['/library/lessons/' => 'Lessons', '/library/folder/' => 'Folder'] as $url => $name) {
            $page = $this->open($url);
            self::assertStringStartsWith($name . ' — ', $this->text($page, 'title'));
            self::assertNull($page->querySelector('meta[name="description"]'), $url);
        }

        LibraryCategory::query()->update(['meta_title' => 'Free lessons', 'meta_description' => 'For everybody']);
        foreach (['/library/lessons/' => 'Lessons', '/library/folder/' => 'Folder'] as $url => $name) {
            $this->assertTags($this->open($url), 'Free lessons', 'For everybody', $name);
        }

        self::assertNull($this->open('/library/')->querySelector('meta[name="description"]'));
        $main = $this->withConfig(
            ['johncms' => ['library_meta_title' => 'Read free', 'library_meta_description' => 'Lessons and books']],
            fn (): HTMLDocument => $this->open('/library/')
        );
        $this->assertTags($main, 'Read free', 'Lessons and books', 'Библиотека');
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
        return $this->open((string) $this->container()->get(LibraryArticlePathService::class)->getArticleUrlById($article));
    }

    private function assertTags(HTMLDocument $page, string $title, string $description, string $heading): void
    {
        self::assertStringStartsWith($title . ' | ', $this->text($page, 'title'));
        self::assertSame($description, $page->querySelector('meta[name="description"]')?->getAttribute('content'));
        self::assertSame($heading, $this->text($page, 'h1'));
    }

    private function text(HTMLDocument $page, string $selector): string
    {
        return trim((string) $page->querySelector($selector)?->textContent);
    }

    private function open(string $url): HTMLDocument
    {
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
