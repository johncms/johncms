<?php

declare(strict_types=1);

namespace Tests\Functional\Comments;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Comments\Application\CommentMentions;
use Johncms\Mentions\MentionNotifier;
use Johncms\Notifications\Notification;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A comment naming @login tells the member, if they may read the discussion: a photo of a private
 * album tells nobody but those who see the album.
 */
final class CommentMentionsTest extends FunctionalTestCase
{
    private User $owner;
    private User $mentioned;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->member('owner');
        $this->mentioned = $this->member('mentioned');
    }

    public function testACommentTellsTheMentionedMember(): void
    {
        $photo = $this->photo(access: 4);

        $response = $this->postForm('/album/photo/' . $photo . '/comments', ['text' => '<p>Look, @mentioned</p>'], $this->owner);

        self::assertSame(302, $response->getStatusCode());
        $notification = Notification::query()->withoutGlobalScope('access')->where('module', MentionNotifier::MODULE)->sole();
        self::assertSame($this->mentioned->id, (int) $notification->user_id);
        self::assertSame(CommentMentions::EVENT, $notification->event_type);
    }

    public function testAPrivateAlbumIsNotGivenAwayByAMention(): void
    {
        $photo = $this->photo(access: 1);

        $this->postForm('/album/photo/' . $photo . '/comments', ['text' => '<p>Look, @mentioned</p>'], $this->owner);

        self::assertSame(1, Capsule::table('comments')->count());
        self::assertSame([], $this->told());
    }

    public function testTooManyMentionsAreRefused(): void
    {
        $photo = $this->photo(access: 4);

        $this->withConfig(
            ['johncms' => ['mentions' => ['max_per_text' => 1]]],
            fn () => $this->postForm('/album/photo/' . $photo . '/comments', ['text' => '<p>@mentioned @owner @other</p>'], $this->owner),
        );

        self::assertSame(0, Capsule::table('comments')->count());
    }

    public function testADeletedCommentTakesTheMentionBack(): void
    {
        $photo = $this->photo(access: 4);
        $this->postForm('/album/photo/' . $photo . '/comments', ['text' => '<p>Look, @mentioned</p>'], $this->owner);
        $comment = (int) Capsule::table('comments')->value('id');

        $this->postForm('/album/photo/' . $photo . '/comments/delete', ['comment_id' => $comment, 'confirmed' => '1'], $this->owner);

        self::assertSame([], $this->told());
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

    private function photo(int $access): int
    {
        $albumId = Fixture::insert('cms_album_cat', [
            'user_id' => $this->owner->id,
            'name'    => 'An album',
            'access'  => $access,
        ]);

        return Fixture::insert('cms_album_files', [
            'user_id'  => $this->owner->id,
            'album_id' => $albumId,
            'img_name' => 'photo.jpg',
            'tmb_name' => 'photo_tmb.jpg',
        ]);
    }

    private function member(string $login): User
    {
        return FunctionalUserFactory::create(['name' => ucfirst($login), 'name_lat' => $login, 'datereg' => time() - 2 * 86400]);
    }
}
