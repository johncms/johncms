<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Modules\Admin\Application\UseCases\DeleteUserUseCase;
use Johncms\Modules\Forum\Application\Services\ForumFormTokens;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The counter in the account of an author is the number of their posts readers see: it follows
 * every way a post appears, goes out of sight, comes back or is deleted.
 */
final class ForumAuthorPostCountTest extends FunctionalTestCase
{
    private int $section;
    private int $topic;
    private User $author;
    private User $other;
    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        // Counters that went wrong long ago: whatever touches the author puts them right.
        $this->author = FunctionalUserFactory::create(['name' => 'Author', 'postforum' => 90]);
        $this->other = FunctionalUserFactory::create(['name' => 'Other', 'postforum' => 90]);
        $this->supervisor = FunctionalUserFactory::createSupervisor();
        $this->section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = $this->topic('a-topic');
    }

    public function testAnAnswerIsCounted(): void
    {
        $answered = $this->post($this->topic, $this->other);
        $this->post($this->topic, $this->author);

        $response = $this->postForm('/forum/reply-message/' . $answered . '/', [
            'msg'    => '<p>An answer to that</p>',
            'token'  => $this->container()->get(ForumFormTokens::class)->issue(),
            'submit' => '1',
        ], $this->author);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame(2, $this->counted($this->author));
    }

    public function testAPostHiddenAndRestored(): void
    {
        $post = $this->post($this->topic, $this->author);
        $this->post($this->topic, $this->author);

        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1'], $this->supervisor);
        self::assertSame(1, $this->counted($this->author));

        $this->postForm('/forum/restore-post/' . $post . '/', [], $this->supervisor);
        self::assertSame(2, $this->counted($this->author));
    }

    public function testATopicHiddenAndRestoredCountsForEveryAuthorInIt(): void
    {
        $this->post($this->topic, $this->author);
        $this->post($this->topic, $this->other);
        $this->post($this->topic('elsewhere'), $this->other);

        $this->postForm('/forum/delete-topic/' . $this->topic . '/', ['confirmed' => '1'], $this->supervisor);
        self::assertSame([0, 1], [$this->counted($this->author), $this->counted($this->other)]);

        $this->postForm('/forum/restore-topic/' . $this->topic . '/', [], $this->supervisor);
        self::assertSame([1, 2], [$this->counted($this->author), $this->counted($this->other)]);
    }

    public function testATopicDeletedForGood(): void
    {
        $this->post($this->topic, $this->author);

        $this->postForm('/forum/delete-topic/' . $this->topic . '/', ['confirmed' => '1', 'del' => '2'], $this->supervisor);

        self::assertSame(0, $this->counted($this->author));
    }

    public function testSeveralPostsHiddenAtOnceAndThenAllOfThem(): void
    {
        $first = $this->post($this->topic, $this->author);
        $second = $this->post($this->topic, $this->author);
        $last = $this->post($this->topic, $this->other);

        $this->hide([$first]);
        self::assertSame(1, $this->counted($this->author));

        // Choosing the rest hides the topic instead of its posts.
        $this->hide([$second, $last]);
        self::assertSame([0, 0], [$this->counted($this->author), $this->counted($this->other)]);
    }

    public function testASectionDeletedWithItsTopics(): void
    {
        $this->post($this->topic, $this->author);
        $this->post($this->topic, $this->other);
        $kept = Fixture::insert('forum_sections', ['name' => 'Kept', 'slug' => 'kept', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->post($this->topic('kept-topic', ['section_id' => $kept]), $this->other);

        $this->postForm('/admin/forum/sections/' . $this->section . '/delete', ['mode' => 'destroy'], $this->supervisor);

        self::assertSame([0, 1], [$this->counted($this->author), $this->counted($this->other)]);
    }

    public function testDeletingAnAccountWithItsTopicsCountsForThoseWhoWroteThere(): void
    {
        $this->post($this->topic, $this->other);
        $this->post($this->topic('of-another', ['user_id' => $this->other->id]), $this->other);

        $this->container()->get(DeleteUserUseCase::class)->execute($this->author->id, deleteComments: false, deleteForum: true);

        self::assertSame(1, $this->counted($this->other));
    }

    public function testTheMigrationCountsEveryAccountAnew(): void
    {
        $this->post($this->topic, $this->author);
        $this->post($this->topic, $this->author, ['deleted' => 1]);
        $this->post($this->topic('hidden', ['deleted' => 1]), $this->author);

        $migration = require ROOT_PATH . 'modules/johncms/forum/migrations/2026_12_25_120001_recount_author_posts.php';
        $migration->bind($this->container()->get(SchemaInterface::class), $this->container()->get(ConnectionInterface::class));
        $migration->up();

        self::assertSame([1, 0], [$this->counted($this->author), $this->counted($this->other)]);
    }

    /**
     * @param list<int> $posts
     */
    private function hide(array $posts): void
    {
        $this->postForm(
            '/forum/bulk-delete-posts/' . $this->topic . '/',
            ['confirmed' => '1', 'post_ids' => array_map(strval(...), $posts)],
            $this->supervisor,
        );
    }

    private function counted(User $user): int
    {
        return (int) Capsule::table('users')->where('id', $user->id)->value('postforum');
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function topic(string $slug, array $attributes = []): int
    {
        return Fixture::insert('forum_topic', $attributes + [
            'section_id' => $this->section,
            'name'       => $slug,
            'slug'       => $slug,
            'user_id'    => $this->author->id,
            'user_name'  => 'Author',
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function post(int $topic, User $author, array $attributes = []): int
    {
        return Fixture::insert('forum_messages', $attributes + [
            'topic_id'  => $topic,
            'user_id'   => $author->id,
            'user_name' => $author->name,
            'date'      => time() - 3600,
            'text'      => 'A post',
        ]);
    }
}
