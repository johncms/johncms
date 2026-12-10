<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Every paginated list of the forum has one address per page: the first one goes without the
 * parameter, and a page beyond the list leads to its last page instead of an empty one.
 */
final class ForumPaginationGuardTest extends FunctionalTestCase
{
    private int $section;
    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Fixture::insert('forum_sections', ['name' => 'Community', 'slug' => 'community', 'parent' => 0, 'description' => '', 'section_type' => 0]);
        $this->section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => $category, 'description' => '', 'section_type' => 1, 'access' => 2]);
        $this->topic = Fixture::insert('forum_topic', [
            'section_id'     => $this->section,
            'name'           => 'A topic',
            'slug'           => 'a-topic',
            'user_id'        => 1,
            'user_name'      => 'Author',
            'deleted'        => 0,
            'closed'         => 0,
            'pinned'         => 0,
            'last_post_date' => time(),
        ]);
        Fixture::insert('forum_messages', ['topic_id' => $this->topic, 'user_id' => 1, 'user_name' => 'Author', 'date' => time(), 'text' => 'Hello']);
        Fixture::insert('cms_forum_vote', ['type' => 1, 'topic' => $this->topic, 'name' => 'Tea or coffee?', 'time' => time()]);
        Fixture::insert('cms_forum_vote', ['type' => 2, 'topic' => $this->topic, 'name' => 'Tea']);
    }

    /** @return iterable<string, array{string}> */
    public static function lists(): iterable
    {
        yield 'topic' => ['/forum/community/talk/a-topic-{topic}/'];
        yield 'section' => ['/forum/community/talk/'];
        yield 'unread' => ['/forum/unread/'];
        yield 'topics of a period' => ['/forum/topics-period/?vr=48'];
        yield 'files' => ['/forum/files/?do=1'];
        yield 'poll voters' => ['/forum/poll-voters/{topic}/'];
        yield 'topic visitors' => ['/forum/topic-visitors/{topic}/'];
        yield 'forum visitors' => ['/forum/visitors/'];
        // The full-text search itself needs MySQL: the page without a query stands for it.
        yield 'search' => ['/forum/search/'];
    }

    #[DataProvider('lists')]
    public function testAPageBeyondTheListLeadsToItsLastPage(string $url): void
    {
        $url = str_replace('{topic}', (string) $this->topic, $url);
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());
        $separator = str_contains($url, '?') ? '&' : '?';

        self::assertSame(200, $this->handleRequest($url, cookies: $cookies)->getStatusCode());
        self::assertSame($url, $this->handleRequest($url . $separator . 'page=9', cookies: $cookies)->headers->get('Location'));
        self::assertSame($url, $this->handleRequest($url . $separator . 'page=1', cookies: $cookies)->headers->get('Location'));
    }
}
