<?php

declare(strict_types=1);

namespace Tests\Functional\Reactions;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Forum\Application\Reactions\ForumPostReactionSubject;
use Johncms\Modules\Forum\Application\Services\ForumTopicStatsRecalculator;
use Johncms\Notifications\Notification;
use Johncms\Reactions\Application\ReactionNotifier;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

/**
 * The author of a post hears of its reactions in one notification that gathers the members until
 * it is read: the latest first, a member who takes the reaction back leaves it, and nobody is told
 * of a reaction to their own post or of one replaced.
 */
final class ReactionNotificationsTest extends FunctionalTestCase
{
    private const array SET = [':D', ':P', ':)', ':('];

    private User $author;
    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();
        SmileyFixture::standard($this->container());

        $this->author = FunctionalUserFactory::create(['name' => 'Author']);
        $section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = Fixture::insert('forum_topic', [
            'section_id' => $section,
            'name'       => 'A <topic>',
            'slug'       => 'a-topic',
            'user_id'    => $this->author->id,
            'user_name'  => 'Author',
            'deleted'    => 0,
            'closed'     => 0,
            'pinned'     => 0,
        ]);
    }

    public function testTheMembersWhoReactBeforeTheAuthorReadsGatherInOneNotification(): void
    {
        $post = $this->post();

        $this->react($post, ':D', FunctionalUserFactory::create(['name' => 'Anna']));
        $this->react($post, ':P', FunctionalUserFactory::create(['name' => 'Boris']));

        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame(2, $notifications[0]['count']);
        self::assertSame(['Boris', 'Anna'], array_column($notifications[0]['users'], 'name'), 'The latest member comes first.');
        self::assertSame('/forum/post/' . $post . '/', $notifications[0]['url']);

        $message = (string) Notification::query()->withoutGlobalScope('access')->where('module', ReactionNotifier::MODULE)->firstOrFail()->message;
        self::assertStringContainsString('<b>Boris</b>', $message);
        self::assertStringContainsString('<b>Anna</b>', $message);
        self::assertStringContainsString('A &lt;topic&gt;', $message, 'The name of the topic is escaped.');
    }

    public function testAReactionToOnesOwnPostTellsNobody(): void
    {
        $this->react($this->post(), ':D', $this->author);

        self::assertSame([], $this->notifications());
    }

    public function testReplacingAReactionCountsTheMemberOnce(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();

        $this->react($post, ':D', $member);
        $first = $this->notifications()[0]['picture'];
        $this->react($post, ':P', $member);

        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame(1, $notifications[0]['count']);
        self::assertNotSame($first, $notifications[0]['picture'], 'The notification shows the smiley the member holds now.');
    }

    public function testAMemberTakingTheReactionBackLeavesTheNotification(): void
    {
        $post = $this->post();
        $anna = FunctionalUserFactory::create(['name' => 'Anna']);
        $boris = FunctionalUserFactory::create(['name' => 'Boris']);

        $this->react($post, ':D', $anna);
        $this->react($post, ':D', $boris);
        $this->react($post, ':D', $anna);

        $notifications = $this->notifications();
        self::assertSame(1, $notifications[0]['count']);
        self::assertSame(['Boris'], array_column($notifications[0]['users'], 'name'));

        $this->react($post, ':D', $boris);
        self::assertSame([], $this->notifications(), 'Nobody is left in it: it goes.');
    }

    /** A member no longer named among the latest ones is still counted out and in again. */
    public function testAMemberBeyondTheNamedOnesIsCountedWhenTheyComeAndGo(): void
    {
        $post = $this->post();
        $first = FunctionalUserFactory::create(['name' => 'First']);
        $this->react($post, ':D', $first);
        for ($i = 0; $i < 50; $i++) {
            $this->react($post, ':D', FunctionalUserFactory::create());
        }
        self::assertSame(51, $this->notifications()[0]['count']);
        self::assertNotContains('First', array_column($this->notifications()[0]['users'], 'name'));

        $this->react($post, ':D', $first);
        self::assertSame(50, $this->notifications()[0]['count']);

        $this->react($post, ':D', $first);
        self::assertSame(51, $this->notifications()[0]['count']);
    }

    public function testAReactionAfterTheAuthorReadTheNotificationStartsANewOne(): void
    {
        $post = $this->post();

        $this->react($post, ':D', FunctionalUserFactory::create());
        Capsule::table('notifications')->where('user_id', $this->author->id)->update(['read_at' => date('Y-m-d H:i:s')]);
        $this->react($post, ':D', FunctionalUserFactory::create());

        self::assertCount(2, $this->notifications());
    }

    public function testAnAuthorWhoTurnedThemOffIsNotTold(): void
    {
        Capsule::table('users')->where('id', $this->author->id)->update(['notification_settings' => json_encode([ReactionNotifier::SETTING => false])]);

        $this->react($this->post(), ':D', FunctionalUserFactory::create());

        self::assertSame([], $this->notifications());
    }

    public function testTheNotificationsGoWithTheDeletedPosts(): void
    {
        $post = $this->post();
        $this->react($post, ':D', FunctionalUserFactory::create());

        $this->container()->get(ReactionsService::class)->deleteForSubjects(ForumPostReactionSubject::TYPE, [$post]);

        self::assertSame([], $this->notifications());
    }

    public function testTheSettingIsSavedWithTheOtherNotificationSettings(): void
    {
        $response = $this->postForm('/notifications/settings/', ['show_forum_unread' => 1], $this->author);

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertFalse(User::query()->findOrFail($this->author->id)->notification_settings[ReactionNotifier::SETTING]);
    }

    private function react(int $post, string $code, User $member): void
    {
        $response = $this->withConfig(
            ['johncms' => ['reactions' => ['enabled' => true, 'allowed' => self::SET, 'max_kinds' => 8]]],
            fn (): Response => $this->postForm('/reactions/' . ForumPostReactionSubject::TYPE . '/' . $post, ['reaction' => $code], $member),
        );
        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
    }

    private function post(): int
    {
        $id = Fixture::insert('forum_messages', [
            'topic_id'  => $this->topic,
            'user_id'   => $this->author->id,
            'user_name' => 'Author',
            'date'      => time(),
            'text'      => 'A post',
        ]);
        $this->container()->get(ForumTopicStatsRecalculator::class)->recalculate($this->topic);

        return $id;
    }

    /**
     * The fields of the reaction notifications of the author, the oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private function notifications(): array
    {
        return Capsule::table('notifications')
            ->where('module', ReactionNotifier::MODULE)
            ->where('user_id', $this->author->id)
            ->orderBy('id')
            ->pluck('fields')
            ->map(static fn (mixed $fields): array => json_decode((string) $fields, true))
            ->all();
    }
}
