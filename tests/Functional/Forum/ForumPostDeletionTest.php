<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Johncms\Modules\Forum\Application\Services\ForumTopicStatsRecalculator;
use Johncms\Modules\Forum\Domain\Models\ForumFile;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A post is deleted from the dialog of the topic page and restored by a form: opening an address
 * changes nothing, and a deletion the dialog did not confirm is refused. Deleting for good is a
 * choice of the dialog, made only with the permission for it.
 */
final class ForumPostDeletionTest extends FunctionalTestCase
{
    private int $topic;
    private int $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = FunctionalUserFactory::create(['name' => 'Author'])->id;
        $section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = Fixture::insert('forum_topic', [
            'section_id' => $section,
            'name'       => 'A topic',
            'slug'       => 'a-topic',
            'user_id'    => $this->author,
            'user_name'  => 'Author',
            'deleted'    => 0,
            'closed'     => 0,
            'pinned'     => 0,
        ]);
    }

    public function testAPostIsHiddenOnlyByAConfirmedForm(): void
    {
        $this->post('first');
        $post = $this->post('second');
        $moderator = FunctionalUserFactory::createSupervisor();

        $this->handleRequest('/forum/delete-post/' . $post . '/', cookies: $this->actingAs($moderator));
        self::assertFalse($this->isHidden($post), 'Opening the address changes nothing.');

        self::assertSame(409, $this->postForm('/forum/delete-post/' . $post . '/', [], $moderator)->getStatusCode());
        self::assertFalse($this->isHidden($post));

        $hidden = $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1'], $moderator);

        self::assertSame(302, $hidden->getStatusCode());
        self::assertTrue($this->isHidden($post), 'Without a choice the post is hidden, not deleted.');
    }

    public function testAPostIsDeletedForGoodWhenThatIsChosen(): void
    {
        $this->post('first');
        $post = $this->post('second');

        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1', 'action' => 'delete'], FunctionalUserFactory::createSupervisor());

        self::assertFalse(ForumMessage::query()->whereKey($post)->exists());
    }

    public function testDeletingForGoodTakesThePermissionForIt(): void
    {
        $this->post('first');
        $post = $this->post('second');
        $moderator = FunctionalUserFactory::createWithPermissions(['forum.topic.moderate', 'forum.deleted.view']);

        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1', 'action' => 'delete'], $moderator);

        self::assertTrue(ForumMessage::query()->whereKey($post)->exists(), 'Without the permission the post is only hidden.');
        self::assertTrue($this->isHidden($post));
    }

    public function testDeletingTheLastPostInSightHidesTheTopic(): void
    {
        $post = $this->post('the only one');

        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1'], FunctionalUserFactory::createSupervisor());

        self::assertTrue((bool) ForumTopic::query()->withoutGlobalScopes()->findOrFail($this->topic)->deleted);
    }

    public function testDeletingAHiddenPostForGoodKeepsTheTopicOfTheOnlyPostInSight(): void
    {
        $visible = $this->post('in sight');
        $hidden = $this->post('hidden', ['deleted' => 1]);

        $this->deleteForGood($hidden);

        self::assertFalse(ForumMessage::query()->whereKey($hidden)->exists());
        self::assertFalse($this->isHidden($visible));
        self::assertFalse((bool) $this->topicOnRecord()?->deleted);
        self::assertSame(1, (int) User::query()->findOrFail($this->author)->postforum);
    }

    public function testATopicLeftWithHiddenPostsAloneIsHidden(): void
    {
        $visible = $this->post('in sight');
        $hidden = $this->post('hidden', ['deleted' => 1]);

        $this->deleteForGood($visible);

        self::assertFalse(ForumMessage::query()->whereKey($visible)->exists());
        self::assertTrue($this->isHidden($hidden), 'It may still be restored.');
        self::assertTrue((bool) $this->topicOnRecord()?->deleted);
    }

    public function testATopicGoesWithItsVeryLastPost(): void
    {
        $this->deleteForGood($this->post('the only one'));

        self::assertNull($this->topicOnRecord());
    }

    public function testAHiddenTopicGoesWithItsVeryLastPostToo(): void
    {
        $post = $this->post('the only one');
        ForumTopic::query()->whereKey($this->topic)->update(['deleted' => 1]);

        $this->deleteForGood($post);

        self::assertNull($this->topicOnRecord());
    }

    public function testHidingAPostHiddenAlreadyChangesNothing(): void
    {
        $visible = $this->post('in sight');
        $hidden = $this->post('hidden', ['deleted' => 1, 'deleted_by' => 'Alex']);

        $this->postForm('/forum/delete-post/' . $hidden . '/', ['confirmed' => '1'], FunctionalUserFactory::createSupervisor());

        self::assertFalse($this->isHidden($visible));
        self::assertFalse((bool) $this->topicOnRecord()?->deleted);
        self::assertSame('Alex', ForumMessage::query()->findOrFail($hidden)->deleted_by);
    }

    public function testAPostIsRestoredOnlyByAForm(): void
    {
        $this->post('first');
        $post = $this->post('second', ['deleted' => 1, 'deleted_by' => 'Alex']);
        $moderator = FunctionalUserFactory::createSupervisor();

        $this->handleRequest('/forum/restore-post/' . $post . '/', cookies: $this->actingAs($moderator));
        self::assertTrue($this->isHidden($post), 'Opening the address changes nothing.');

        self::assertSame(302, $this->postForm('/forum/restore-post/' . $post . '/', [], $moderator)->getStatusCode());
        self::assertFalse($this->isHidden($post));
    }

    public function testAFileOfAPostIsDeletedOnlyByAConfirmedForm(): void
    {
        $post = $this->post('with a file');
        $file = Fixture::insert('cms_forum_files', [
            'topic'    => $this->topic,
            'post'     => $post,
            'time'     => time(),
            'filename' => 'missing-on-disk.zip',
            'filetype' => 1,
            'del'      => 0,
        ]);
        $moderator = FunctionalUserFactory::createSupervisor();
        $address = '/forum/delete-post-file/' . $post . '/' . $file . '/';

        $this->handleRequest($address, cookies: $this->actingAs($moderator));
        self::assertTrue(ForumFile::query()->withoutGlobalScopes()->whereKey($file)->exists(), 'Opening the address changes nothing.');

        self::assertSame(409, $this->postForm($address, [], $moderator)->getStatusCode());
        self::assertTrue(ForumFile::query()->withoutGlobalScopes()->whereKey($file)->exists());

        self::assertSame(302, $this->postForm($address, ['confirmed' => '1'], $moderator)->getStatusCode());
        self::assertFalse(ForumFile::query()->withoutGlobalScopes()->whereKey($file)->exists());
    }

    public function testAHiddenPostIsShownToTheModeratorWithTheResultSaid(): void
    {
        $this->post('first');
        $post = $this->post('second');
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        $response = $this->handleRequest(
            uri: '/forum/delete-post/' . $post . '/',
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1']),
            cookies: $cookies,
        );

        self::assertStringEndsWith('#post-' . $post, (string) $response->headers->get('Location'));
        $page = (string) $this->handleRequest((string) $response->headers->get('Location'), cookies: $cookies)->getContent();
        self::assertStringContainsString('data-toast="success">' . d__('forum', 'The post is hidden') . '<', $page);
    }

    public function testThePageAfterAPostDeletedForGoodSaysSo(): void
    {
        $this->post('first');
        $post = $this->post('second');
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        $response = $this->handleRequest(
            uri: '/forum/delete-post/' . $post . '/',
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1', 'action' => 'delete']),
            cookies: $cookies,
        );

        self::assertStringNotContainsString('#post-', (string) $response->headers->get('Location'));
        $page = (string) $this->handleRequest((string) $response->headers->get('Location'), cookies: $cookies)->getContent();
        self::assertStringContainsString('data-toast="success">' . d__('forum', 'The post is deleted') . '<', $page);
    }

    public function testTheSectionSaysTheTopicOfTheOnlyPostIsHidden(): void
    {
        $post = $this->post('the only one');
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        $response = $this->handleRequest(
            uri: '/forum/delete-post/' . $post . '/',
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1']),
            cookies: $cookies,
        );

        $page = (string) $this->handleRequest((string) $response->headers->get('Location'), cookies: $cookies)->getContent();
        self::assertStringContainsString('data-toast="success">' . d__('forum', 'The topic is hidden') . '<', $page);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function post(string $text, array $attributes = []): int
    {
        $id = Fixture::insert('forum_messages', $attributes + [
            'topic_id'  => $this->topic,
            'user_id'   => $this->author,
            'user_name' => 'Author',
            'date'      => time(),
            'text'      => $text,
        ]);
        $this->container()->get(ForumTopicStatsRecalculator::class)->recalculate($this->topic);

        return $id;
    }

    private function deleteForGood(int $post): void
    {
        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1', 'action' => 'delete'], FunctionalUserFactory::createSupervisor());
    }

    private function topicOnRecord(): ?ForumTopic
    {
        return ForumTopic::query()->withoutGlobalScopes()->find($this->topic);
    }

    private function isHidden(int $post): bool
    {
        return (bool) ForumMessage::query()->findOrFail($post)->deleted;
    }
}
