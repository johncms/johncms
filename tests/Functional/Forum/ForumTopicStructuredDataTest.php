<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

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
        self::assertSame("A question about the forum.\necho 1;", $posting['text'], 'The whole text, the code included.');
        self::assertSame(['@type' => 'Person', 'name' => 'Author'], $posting['author']);
        self::assertSame(date(DATE_ATOM, 1_700_000_000), $posting['datePublished']);
        self::assertSame(2, $posting['interactionStatistic']['userInteractionCount']);
        self::assertStringEndsWith('/forum/talk/topic-' . $topic . '/', $posting['url']);
    }

    public function testTheAnswersOfThePageAreItsComments(): void
    {
        $topic = $this->topic(posts: 5);
        $this->post($topic, '<p>Question</p>');
        $answer = $this->post($topic, '<blockquote><p>Question</p></blockquote><p>' . str_repeat('word ', 200) . '</p><p>The end.</p>', date: 1_700_000_100);
        $this->post($topic, '<p>Hidden</p>', deleted: true);
        $this->post($topic, '<oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed>');
        $last = $this->post($topic, '<p>Thanks</p>');

        $uri = '/forum/talk/topic-' . $topic . '/';
        foreach ([$this->page($uri), $this->page($uri, $this->actingAs(FunctionalUserFactory::createSupervisor()))] as $page) {
            $posting = $this->posting($page);
            self::assertNotNull($posting);
            self::assertSame(4, $posting['commentCount']);
            self::assertCount(2, $posting['comment'], 'No first post, no hidden one, none without a text.');
            self::assertSame('Comment', $posting['comment'][0]['@type']);
            self::assertStringEndsWith($uri . '#post-' . $answer, $posting['comment'][0]['url']);
            self::assertSame(trim(str_repeat('word ', 200)) . "\nThe end.", $posting['comment'][0]['text'], 'Whole, without the quote.');
            self::assertSame(['@type' => 'Person', 'name' => 'Author'], $posting['comment'][0]['author']);
            self::assertSame(1_700_000_100, strtotime($posting['comment'][0]['datePublished']));
            self::assertStringEndsWith('#post-' . $last, $posting['comment'][1]['url']);
            self::assertNotNull($page->querySelector('#post-' . $answer), 'The address leads to the post.');
        }
    }

    public function testALaterPageCarriesItsOwnAnswersAndTheTopicOfTheFirst(): void
    {
        $topic = $this->topic(posts: 11);
        $this->post($topic, '<p>Question</p>');
        for ($i = 1; $i <= 10; $i++) {
            $this->post($topic, '<p>Answer ' . $i . '</p>');
        }

        $uri = '/forum/talk/topic-' . $topic . '/';
        $posting = $this->posting($this->page($uri . '?page=2'));

        self::assertNotNull($posting);
        self::assertStringEndsWith($uri, $posting['url']);
        self::assertSame('Question', $posting['text']);
        self::assertSame(['Answer 10'], array_column($posting['comment'], 'text'));
        self::assertStringContainsString($uri . '?page=2#post-', $posting['comment'][0]['url']);
    }

    public function testATopicWithoutAnswersHasNoComments(): void
    {
        $topic = $this->topic(posts: 1);
        $this->post($topic, '<p>Question</p>');

        self::assertArrayNotHasKey('comment', $this->posting($this->page('/forum/talk/topic-' . $topic . '/')) ?? ['comment' => []]);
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

    /** @param array<string, string> $cookies */
    private function page(string $uri, array $cookies = []): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $cookies);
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

    private function post(int $topic, string $text, bool $deleted = false, ?int $date = null): int
    {
        return Fixture::insert('forum_messages', [
            'topic_id'  => $topic,
            'user_name' => 'Author',
            'date'      => $date ?? time(),
            'text'      => $text,
            'deleted'   => $deleted ? 1 : 0,
        ]);
    }
}
