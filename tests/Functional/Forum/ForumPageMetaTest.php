<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * The title and the description of a list of topics and of a topic name the page from the second
 * one onward.
 */
final class ForumPageMetaTest extends FunctionalTestCase
{
    public function testTheFirstPageOfASectionHasNoNumber(): void
    {
        $this->topic($this->section(), 1);

        $html = (string) $this->handleRequest('/forum/talk/')->getContent();

        self::assertStringContainsString('<title>Talk', $html);
        self::assertStringContainsString('<meta name="description" content="About talk">', $html);
        self::assertStringNotContainsString('Talk — ', $html);
    }

    public function testTheSecondPageOfASectionNamesItsNumber(): void
    {
        $section = $this->section();
        // More topics than fit on a page of the default size: page 2 has to exist, or it redirects.
        for ($i = 1; $i <= 11; $i++) {
            $this->topic($section, $i);
        }

        $html = $this->secondPage('/forum/talk/');

        self::assertStringContainsString('<title>Talk' . $this->suffix(), $html);
        self::assertStringContainsString('<meta name="description" content="About talk' . $this->suffix() . '">', $html);
    }

    public function testTheSecondPageOfATopicNamesItsNumber(): void
    {
        $topic = $this->topic($this->section(), 1, 'About the topic');
        for ($i = 1; $i <= 11; $i++) {
            Fixture::insert('forum_messages', ['topic_id' => $topic, 'user_name' => 'Author', 'date' => time(), 'text' => 'Post ' . $i]);
        }

        $html = $this->secondPage('/forum/talk/topic-1-' . $topic . '/');

        self::assertStringContainsString('<title>Topic 1' . $this->suffix(), $html);
        self::assertStringContainsString('<meta name="description" content="About the topic' . $this->suffix() . '">', $html);
    }

    public function testATopicWithoutItsOwnDescriptionIsDescribedByItsFirstPost(): void
    {
        $topic = $this->topic($this->section(), 1);
        $this->post($topic, '<p>A question</p><pre><code>echo 1;</code></pre><p>about the forum.</p>');
        $this->post($topic, '<p>An answer</p>');

        $html = $this->withTopicDescription('#text#', '/forum/talk/topic-1-' . $topic . '/');

        self::assertStringContainsString('<meta name="description" content="A question about the forum.">', $html);
    }

    public function testADeletedFirstPostIsPassedOver(): void
    {
        $topic = $this->topic($this->section(), 1);
        $this->post($topic, '<p>Removed by a moderator</p>', deleted: true);
        $this->post($topic, '<p>What stays</p>');

        $html = $this->withTopicDescription('#text#', '/forum/talk/topic-1-' . $topic . '/');

        self::assertStringContainsString('<meta name="description" content="What stays">', $html);
    }

    public function testAFirstPostOfNothingButVideoGivesTheNameOfTheTopic(): void
    {
        $topic = $this->topic($this->section(), 1);
        $this->post($topic, '<oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed>');

        $html = $this->withTopicDescription('#name#: #text#', '/forum/talk/topic-1-' . $topic . '/');

        self::assertStringContainsString('<meta name="description" content="Topic 1: Topic 1">', $html);
    }

    public function testATemplateThatGivesOnlyTheNameLeavesNoDescription(): void
    {
        $section = Fixture::insert('forum_sections', [
            'name'         => 'Quiet',
            'slug'         => 'quiet',
            'parent'       => 0,
            'section_type' => 1,
            'description'  => '',
        ]);
        $this->topic($section, 1);

        $html = (string) $this->withConfig(
            ['forum' => ['settings' => ['section_description' => '#name#']]],
            fn() => $this->handleRequest('/forum/quiet/')->getContent()
        );

        self::assertStringNotContainsString('<meta name="description"', $html);
    }

    private function withTopicDescription(string $template, string $uri): string
    {
        return (string) $this->withConfig(
            ['forum' => ['settings' => ['topic_description' => $template]]],
            fn() => $this->handleRequest($uri)->getContent()
        );
    }

    private function post(int $topic, string $text, bool $deleted = false): void
    {
        Fixture::insert('forum_messages', [
            'topic_id'  => $topic,
            'user_name' => 'Author',
            'date'      => time(),
            'text'      => $text,
            'deleted'   => $deleted ? 1 : 0,
        ]);
    }

    private function secondPage(string $uri): string
    {
        return (string) $this->withConfig(
            ['johncms' => ['kmess' => 2]],
            fn() => $this->handleRequest($uri, parameters: ['page' => 2])->getContent()
        );
    }

    private function suffix(): string
    {
        return ' — ' . d__('system', 'Page') . ' 2';
    }

    /** A missing topic is titled as the 404 page, not as one more page of the forum. */
    public function testAMissingTopicIsTitledAsAMissingPage(): void
    {
        $response = $this->handleRequest('/forum/talk/topic-1-99999999/');

        self::assertSame(404, $response->getStatusCode());
        self::assertMatchesRegularExpression('~<title>[^<]*404~u', (string) $response->getContent());
    }

    private function section(): int
    {
        return Fixture::insert('forum_sections', [
            'name'             => 'Talk',
            'slug'             => 'talk',
            'parent'           => 0,
            'section_type'     => 1,
            'description'      => '',
            'meta_description' => 'About talk',
        ]);
    }

    private function topic(int $section, int $number, string $description = ''): int
    {
        return Fixture::insert('forum_topic', [
            'section_id'                => $section,
            'name'                      => 'Topic ' . $number,
            'slug'                      => 'topic-' . $number,
            'meta_description'          => $description,
            'user_name'                 => 'Author',
            'post_count'                => 1,
            'mod_post_count'            => 1,
            'last_post_date'            => time(),
            'mod_last_post_date'        => time(),
            'last_post_author_name'     => 'Author',
            'mod_last_post_author_name' => 'Author',
        ]);
    }
}
