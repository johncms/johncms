<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Forum\Application\Services\ForumFormTokens;
use Johncms\Modules\Forum\Application\Services\ForumTopicStatsRecalculator;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The form under a topic is sent by the live list: the answer is the redirect the browser follows
 * with the same header, and the topic answers it with its regions alone. A post refused comes back
 * the same way, with the reason above the form, which keeps the text.
 */
final class ForumLiveReplyTest extends FunctionalTestCase
{
    private const array XHR = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    private int $topic;
    private User $member;
    private string $topicUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $author = FunctionalUserFactory::create(['name' => 'Author']);
        $this->member = FunctionalUserFactory::create(['name' => 'Member']);
        $section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = Fixture::insert('forum_topic', ['section_id' => $section, 'name' => 'A topic', 'slug' => 'a-topic', 'user_id' => $author->id, 'user_name' => 'Author', 'deleted' => 0, 'closed' => 0, 'pinned' => 0]);
        Fixture::insert('forum_messages', ['topic_id' => $this->topic, 'user_id' => $author->id, 'user_name' => 'Author', 'date' => time() - 3600, 'text' => '<p>The first post</p>']);
        $this->container()->get(ForumTopicStatsRecalculator::class)->recalculate($this->topic);
        $this->topicUrl = '/forum/talk/a-topic-' . $this->topic . '/';
    }

    public function testTheTopicAnswersTheLiveListWithItsRegions(): void
    {
        $body = (string) $this->handleRequest($this->topicUrl, server: self::XHR, cookies: $this->actingAs($this->member))->getContent();

        self::assertStringNotContainsString('<html', $body);
        foreach (['forum-posts', 'forum-topic-stats', 'comment-error', 'forum-reply-token'] as $region) {
            self::assertStringContainsString('data-live-list-region="' . $region . '"', $body);
        }
        self::assertStringContainsString('The first post', $body);
    }

    public function testThePostSentComesBackMarkedWithANewToken(): void
    {
        $cookies = $this->actingAs($this->member);
        $token = $this->container()->get(ForumFormTokens::class)->issue();

        $response = $this->send('<p>A live post</p>', $token, $cookies);
        self::assertSame(302, $response->getStatusCode());

        $body = (string) $this->handleRequest((string) $response->headers->get('Location'), server: self::XHR, cookies: $cookies)->getContent();
        $added = (int) Capsule::table('forum_messages')->where('topic_id', $this->topic)->max('id');

        self::assertMatchesRegularExpression('#id="post-' . $added . '"[^>]*data-live-list-target#', $body);
        self::assertStringContainsString('data-toast="success">' . d__('forum', 'Your message is published') . '<', $body);
        self::assertSame(1, preg_match('#name="token" value="([0-9a-f]+)"#', $body, $match));
        self::assertNotSame($token, $match[1], 'The token spent is replaced by the next one.');
    }

    public function testARefusedPostIsSaidAboveTheFormOfTheTopic(): void
    {
        $cookies = $this->actingAs($this->member);

        $response = $this->send('', $this->container()->get(ForumFormTokens::class)->issue(), $cookies);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith($this->topicUrl, (string) $response->headers->get('Location'));
        $body = (string) $this->handleRequest((string) $response->headers->get('Location'), server: self::XHR, cookies: $cookies)->getContent();
        self::assertMatchesRegularExpression('#data-live-list-region="comment-error">\s*<div class="alert alert-danger"#', $body);
        self::assertSame(1, Capsule::table('forum_messages')->where('topic_id', $this->topic)->count());
    }

    public function testWithoutTheScriptARefusedPostStaysOnThePageOfTheForm(): void
    {
        $response = $this->postForm('/forum/new-message/' . $this->topic . '/', [
            'msg'    => '',
            'token'  => $this->container()->get(ForumFormTokens::class)->issue(),
            'submit' => '1',
        ], $this->member);

        self::assertSame(422, $response->getStatusCode());
    }

    /**
     * @param array<string, string> $cookies
     */
    private function send(string $text, string $token, array $cookies): Response
    {
        return $this->handleRequest(
            uri: '/forum/new-message/' . $this->topic . '/',
            method: 'POST',
            parameters: $this->withCsrfToken(['msg' => $text, 'token' => $token, 'submit' => '1']),
            server: self::XHR,
            cookies: $cookies,
        );
    }
}
