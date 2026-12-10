<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * A topic is described to search engines as a forum discussion: its first post as a guest sees
 * it, its answers and the address of the topic without a page.
 */
final class ForumTopicStructuredDataTest extends FunctionalTestCase
{
    public function testATopicIsADiscussion(): void
    {
        $topic = $this->topic(posts: 3);
        $this->post($topic, '<p>A question about the forum.</p><pre><code>echo 1;</code></pre>', date: 1_700_000_000);
        $this->post($topic, '<p>An answer.</p>');

        $page = $this->page('/forum/talk/topic-' . $topic . '/');
        $posting = $this->posting($page);

        self::assertSame('article', $page->querySelector('meta[property="og:type"]')?->getAttribute('content'));
        self::assertNotNull($posting);
        self::assertSame('Topic', $posting['headline']);
        self::assertSame('A question about the forum.', $posting['text']);
        self::assertSame(['@type' => 'Person', 'name' => 'Author'], $posting['author']);
        self::assertSame(date(DATE_ATOM, 1_700_000_000), $posting['datePublished']);
        self::assertSame(2, $posting['interactionStatistic']['userInteractionCount']);
        self::assertStringEndsWith('/forum/talk/topic-' . $topic . '/', $posting['url']);
    }

    public function testADeletedFirstPostIsPassedOver(): void
    {
        $topic = $this->topic(posts: 1);
        $this->post($topic, '<p>Gone</p>', deleted: true);
        $this->post($topic, '<p>What stays</p>');

        self::assertSame('What stays', $this->posting($this->page('/forum/talk/topic-' . $topic . '/'))['text'] ?? null);
    }

    public function testAFirstPostWithoutWordsDescribesNothing(): void
    {
        $topic = $this->topic(posts: 1);
        $this->post($topic, '<oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed>');

        self::assertNull($this->posting($this->page('/forum/talk/topic-' . $topic . '/')));
    }

    /** @return array<string, mixed>|null */
    private function posting(HTMLDocument $page): ?array
    {
        $script = $page->querySelector('script[type="application/ld+json"]');
        if ($script === null) {
            return null;
        }

        foreach (json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'] as $node) {
            if ($node['@type'] === 'DiscussionForumPosting') {
                return $node;
            }
        }

        return null;
    }

    private function page(string $uri): HTMLDocument
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    private function topic(int $posts): int
    {
        $section = Fixture::insert('forum_sections', [
            'name'         => 'Talk',
            'slug'         => 'talk',
            'parent'       => 0,
            'section_type' => 1,
            'description'  => '',
        ]);

        return Fixture::insert('forum_topic', [
            'section_id'                => $section,
            'name'                      => 'Topic',
            'slug'                      => 'topic',
            'user_name'                 => 'Author',
            'post_count'                => $posts,
            'mod_post_count'            => $posts,
            'last_post_date'            => time(),
            'mod_last_post_date'        => time(),
            'last_post_author_name'     => 'Author',
            'mod_last_post_author_name' => 'Author',
        ]);
    }

    private function post(int $topic, string $text, bool $deleted = false, ?int $date = null): void
    {
        Fixture::insert('forum_messages', [
            'topic_id'  => $topic,
            'user_name' => 'Author',
            'date'      => $date ?? time(),
            'text'      => $text,
            'deleted'   => $deleted ? 1 : 0,
        ]);
    }
}
