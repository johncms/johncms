<?php

declare(strict_types=1);

namespace Tests\Functional\Reactions;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\RolePermission;
use Johncms\Comments\Application\CommentReactionSubject;
use Johncms\Modules\Guestbook\Application\Reactions\GuestbookEntryReactionSubject;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Profile\Application\Comments\ProfileGuestbookCommentSubject;
use Johncms\Reactions\Application\ReactionNotifier;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

/**
 * The reactions under the comments of the core and the entries of the guestbook: shown on the
 * page that lists them, put by the same address as on the forum, told to the author, and gone with
 * the comment or the entry. An entry of the admin club is not there for those outside it.
 */
final class CommentAndGuestbookReactionsTest extends FunctionalTestCase
{
    private const array SET = [':D', ':P'];

    protected function setUp(): void
    {
        parent::setUp();
        SmileyFixture::standard($this->container());
    }

    public function testAMemberReactsToACommentAndItsAuthorIsTold(): void
    {
        $owner = FunctionalUserFactory::create();
        $author = FunctionalUserFactory::create();
        $comment = $this->comment($owner, $author);

        self::assertSame(Response::HTTP_OK, $this->react(CommentReactionSubject::TYPE, $comment, FunctionalUserFactory::create(['name' => 'Anna']))->getStatusCode());

        $page = $this->withReactions(fn (): string => (string) $this->handleRequest('/profile/' . $owner->id . '/guestbook', cookies: $this->actingAs($owner))->getContent());
        self::assertStringContainsString('data-reactions-url="/reactions/comment/' . $comment . '"', $page);

        $notification = Capsule::table('notifications')->where('module', ReactionNotifier::MODULE)->where('user_id', $author->id)->sole();
        self::assertSame(CommentReactionSubject::TYPE, $notification->event_type);
        self::assertSame('/profile/' . $owner->id . '/guestbook/comment/' . $comment, json_decode((string) $notification->fields, true)['url']);
    }

    public function testADeletedCommentTakesItsReactionsAndNotificationsWithIt(): void
    {
        $owner = FunctionalUserFactory::create();
        $author = FunctionalUserFactory::create();
        $comment = $this->comment($owner, $author);
        $this->react(CommentReactionSubject::TYPE, $comment, FunctionalUserFactory::create());

        $this->postForm('/profile/' . $owner->id . '/guestbook/delete', ['comment_id' => $comment, 'confirmed' => '1'], $owner);

        self::assertSame(0, Capsule::table('reactions')->where('subject_type', CommentReactionSubject::TYPE)->count());
        self::assertSame(0, Capsule::table('notifications')->where('module', ReactionNotifier::MODULE)->count());
    }

    public function testAMemberReactsToAGuestbookEntry(): void
    {
        $author = FunctionalUserFactory::create();
        $entry = $this->entry($author);

        self::assertSame(Response::HTTP_OK, $this->react(GuestbookEntryReactionSubject::TYPE, $entry, FunctionalUserFactory::create())->getStatusCode());

        $feed = $this->withReactions(fn (): string => (string) $this->handleRequest('/guestbook/', cookies: $this->actingAs(FunctionalUserFactory::create()))->getContent());
        self::assertStringContainsString('data-reactions-url="/reactions/guestbook/' . $entry . '"', $feed);
        self::assertSame(GuestbookEntryReactionSubject::TYPE, Capsule::table('notifications')->where('user_id', $author->id)->value('event_type'));
    }

    public function testAnEntryOfTheAdminClubIsNotThereForAMemberOutsideIt(): void
    {
        $entry = $this->entry(FunctionalUserFactory::create(), adminClub: true);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->react(GuestbookEntryReactionSubject::TYPE, $entry, FunctionalUserFactory::create())->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->react(GuestbookEntryReactionSubject::TYPE, $entry, FunctionalUserFactory::createSupervisor())->getStatusCode());
    }

    /** The club is read with its own permission: a member let in reacts there with the guestbook closed. */
    public function testAnEntryOfTheAdminClubIsThereForAMemberLetIntoTheClubOnly(): void
    {
        RolePermission::query()->where('permission', GuestbookPermissions::VIEW)->delete();
        $entry = $this->entry(FunctionalUserFactory::create(), adminClub: true);
        $staff = FunctionalUserFactory::createWithPermissions([GuestbookPermissions::ADMIN_CLUB_VIEW, GuestbookPermissions::POST]);

        self::assertSame(Response::HTTP_OK, $this->react(GuestbookEntryReactionSubject::TYPE, $entry, $staff)->getStatusCode());
    }

    public function testAMemberBannedFromTheGuestbookCannotReactThere(): void
    {
        $entry = $this->entry(FunctionalUserFactory::create());
        $member = FunctionalUserFactory::create();
        Fixture::insert('cms_ban_users', ['user_id' => $member->id, 'ban_type' => 13, 'ban_time' => time() + 3600]);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->react(GuestbookEntryReactionSubject::TYPE, $entry, $member)->getStatusCode());
    }

    public function testAClearedGuestbookTakesTheReactionsWithIt(): void
    {
        $entry = $this->entry(FunctionalUserFactory::create());
        $this->react(GuestbookEntryReactionSubject::TYPE, $entry, FunctionalUserFactory::create());

        $this->postForm('/guestbook/clean', ['period' => '2', 'confirmed' => '1'], FunctionalUserFactory::createSupervisor());

        self::assertSame(0, Capsule::table('reactions')->where('subject_type', GuestbookEntryReactionSubject::TYPE)->count());
    }

    private function react(string $type, int $id, User $member): Response
    {
        return $this->withReactions(fn (): Response => $this->postForm('/reactions/' . $type . '/' . $id, ['reaction' => ':D'], $member));
    }

    private function withReactions(callable $test): mixed
    {
        return $this->withConfig(['johncms' => ['reactions' => ['enabled' => true, 'allowed' => self::SET, 'max_kinds' => 8]]], $test);
    }

    private function comment(User $owner, User $author): int
    {
        return Fixture::insert('comments', [
            'subject_type' => ProfileGuestbookCommentSubject::TYPE,
            'subject_id'   => $owner->id,
            'user_id'      => $author->id,
            'text'         => '<p>An entry</p>',
            'author_name'  => $author->name,
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function entry(User $author, bool $adminClub = false): int
    {
        return Fixture::insert('guest', [
            'adm'     => $adminClub ? 1 : 0,
            'user_id' => $author->id,
            'name'    => $author->name,
            'text'    => 'A word',
            'time'    => time(),
        ]);
    }
}
