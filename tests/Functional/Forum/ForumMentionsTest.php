<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Johncms\Mentions\MentionNotifier;
use Johncms\Modules\Forum\Application\Services\ForumFormTokens;
use Johncms\Modules\Forum\Application\Services\ForumTopicStatsRecalculator;
use Johncms\Modules\Forum\Application\UseCases\DeleteTopicUseCase;
use Johncms\Notifications\Notification;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A post that names @login tells that member, once, and a deleted topic takes it back. A post
 * naming too many people is refused with the form.
 */
final class ForumMentionsTest extends FunctionalTestCase
{
    private int $section;
    private int $topic;
    private User $writer;
    private User $mentioned;

    protected function setUp(): void
    {
        parent::setUp();

        $this->writer = $this->member('writer');
        $this->mentioned = $this->member('mentioned');
        $this->section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = Fixture::insert('forum_topic', [
            'section_id' => $this->section,
            'name'       => 'A topic',
            'slug'       => 'a-topic',
            'user_id'    => $this->writer->id,
            'user_name'  => $this->writer->name,
            'deleted'    => 0,
            'closed'     => 0,
            'pinned'     => 0,
        ]);
    }

    public function testANewMessageTellsTheMentionedMember(): void
    {
        $response = $this->send('/forum/new-message/' . $this->topic . '/', '<p>What do you think, @mentioned?</p>');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([$this->mentioned->id], $this->told());
    }

    /** The author answered hears of the answer, not of the mention in it as well. */
    public function testTheAuthorOfTheAnsweredPostIsNotToldTwice(): void
    {
        $answered = $this->post($this->mentioned, 'A question');

        $this->send('/forum/reply-message/' . $answered . '/', '<p>@mentioned here is the answer</p>');

        self::assertSame([], $this->told());
    }

    public function testTooManyMentionsAreRefusedWithTheForm(): void
    {
        $response = $this->withConfig(
            ['johncms' => ['mentions' => ['max_per_text' => 1]]],
            fn (): Response => $this->send('/forum/new-message/' . $this->topic . '/', '<p>@mentioned @writer @other</p>'),
        );

        self::assertNotSame(302, $response->getStatusCode());
        self::assertSame([], $this->told());
    }

    public function testAnEditTellsTheMemberItAdds(): void
    {
        // Fresh: a member edits a post only for a while after writing it.
        $post = $this->post($this->writer, 'Nobody named here', writtenAgo: 60);

        $response = $this->send('/forum/edit-post/' . $post, '<p>Now naming @mentioned</p>');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([$this->mentioned->id], $this->told());
    }

    /** A moderator naming a member in a hidden post tells nobody who may not see it. */
    public function testAnEditOfAHiddenPostTellsNobodyWhoCannotSeeIt(): void
    {
        $post = Fixture::insert('forum_messages', [
            'topic_id'   => $this->topic,
            'user_id'    => $this->writer->id,
            'user_name'  => $this->writer->name,
            'date'       => time() - 7200,
            'text'       => 'Nobody named here',
            'deleted'    => 1,
            'deleted_by' => 'Moderator',
        ]);

        $response = $this->postForm('/forum/edit-post/' . $post, [
            'msg'    => '<p>Now naming @mentioned</p>',
            'token'  => $this->container()->get(ForumFormTokens::class)->issue(),
            'submit' => '1',
        ], FunctionalUserFactory::createSupervisor());

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([], $this->told());
    }

    public function testADeletedTopicTakesTheMentionBack(): void
    {
        $this->send('/forum/new-message/' . $this->topic . '/', '<p>@mentioned look</p>');
        self::assertSame([$this->mentioned->id], $this->told());

        $this->container()->get(DeleteTopicUseCase::class)->hideTopic($this->topic, 'Moderator');

        self::assertSame([], $this->told());
    }

    private function send(string $uri, string $text): Response
    {
        return $this->postForm($uri, [
            'msg'    => $text,
            'token'  => $this->container()->get(ForumFormTokens::class)->issue(),
            'submit' => '1',
        ], $this->writer);
    }

    /** @return list<int> */
    private function told(): array
    {
        return Notification::query()
            ->withoutGlobalScope('access')
            ->where('module', MentionNotifier::MODULE)
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    private function post(User $user, string $text, int $writtenAgo = 7200): int
    {
        $id = Fixture::insert('forum_messages', [
            'topic_id'  => $this->topic,
            'user_id'   => $user->id,
            'user_name' => $user->name,
            'date'      => time() - $writtenAgo,
            'text'      => $text,
        ]);
        $this->container()->get(ForumTopicStatsRecalculator::class)->recalculate($this->topic);

        return $id;
    }

    private function member(string $login): User
    {
        return FunctionalUserFactory::create(['name' => ucfirst($login), 'name_lat' => $login, 'datereg' => time() - 2 * 86400]);
    }
}
