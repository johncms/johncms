<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The link to a post has no page of its own: it leads to the page of the topic the post is on for
 * whoever opens it. A search engine keeps the topic rather than the link, and the browser asks
 * again every time, because the page depends on the visitor.
 */
final class ForumPostLinkTest extends FunctionalTestCase
{
    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = Fixture::insert('forum_topic', [
            'section_id' => $section,
            'name'       => 'A topic',
            'slug'       => 'a-topic',
            'user_id'    => 0,
            'user_name'  => 'Author',
            'deleted'    => 0,
            'closed'     => 0,
            'pinned'     => 0,
        ]);
    }

    public function testTheLinkLeadsPermanentlyToThePostOnItsPage(): void
    {
        $post = $this->post([]);

        $response = $this->handleRequest('/forum/post/' . $post . '/');

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
        self::assertSame('/forum/talk/a-topic-' . $this->topic . '/#post-' . $post, $response->headers->get('Location'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testTheDateOfAPostIsItsLink(): void
    {
        $post = $this->post([]);

        $page = HTMLDocument::createFromString((string) $this->handleRequest('/forum/talk/a-topic-' . $this->topic . '/')->getContent(), LIBXML_NOERROR);
        $link = $page->querySelector('#post-' . $post . ' a.site-comment__date[href="/forum/post/' . $post . '/"]');

        self::assertNotNull($link);
        self::assertSame('nofollow', $link->getAttribute('rel'), 'A search engine is not asked to follow it to the page it is on.');
        self::assertTrue($link->hasAttribute('data-message-link'), 'A click copies it.');
        $written = (int) Capsule::table('forum_messages')->where('id', $post)->value('date');
        self::assertSame(gmdate(DATE_ATOM, $written), $link->querySelector('time')?->getAttribute('datetime'));
    }

    public function testAHiddenPostIsFoundOnlyByWhoeverMaySeeIt(): void
    {
        $hidden = $this->post(['deleted' => 1, 'deleted_by' => 'Alex']);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest('/forum/post/' . $hidden . '/')->getStatusCode());

        $moderator = FunctionalUserFactory::createWithPermissions(['forum.deleted.view']);
        $response = $this->handleRequest('/forum/post/' . $hidden . '/', cookies: $this->actingAs($moderator));
        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
    }

    public function testAMissingPostIsNotFound(): void
    {
        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest('/forum/post/999999/')->getStatusCode());
    }

    public function testTheOldAddressOfAPostLeadsToItsLink(): void
    {
        $post = $this->post([]);

        $response = $this->handleRequest('/forum/index.php?act=show_post&id=' . $post . '&page=3');

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
        self::assertSame('/forum/post/' . $post . '/', parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function post(array $attributes): int
    {
        return Fixture::insert('forum_messages', $attributes + [
            'topic_id'  => $this->topic,
            'user_id'   => 0,
            'user_name' => 'Author',
            'date'      => time() - 7200,
            'text'      => 'A post',
        ]);
    }
}
