<?php

declare(strict_types=1);

namespace Tests\Functional\Notifications;

use Dom\HTMLDocument;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * What waits for a signed-in visitor: the list on the notifications page, one line per thing with
 * a link to where it is, and the unread marker in the header.
 *
 * A line is told by the address it leads to, not by its words: the site answers in its own
 * language.
 */
final class SystemNotificationsTest extends FunctionalTestCase
{
    public function testNothingWaitsForAMemberWithNothingToDo(): void
    {
        $page = $this->notificationsOf(FunctionalUserFactory::create());

        self::assertSame([], $this->listed($page));
        self::assertFalse($this->hasUnread($page));
    }

    public function testTheLettersAMemberHasNotReadAreCounted(): void
    {
        $member = FunctionalUserFactory::create();
        $sender = FunctionalUserFactory::create();
        Fixture::insert('cms_contact', ['user_id' => $member->id, 'from_id' => $sender->id]);
        Fixture::insert('cms_mail', ['user_id' => $sender->id, 'from_id' => $member->id, 'text' => 'One']);
        Fixture::insert('cms_mail', ['user_id' => $sender->id, 'from_id' => $member->id, 'text' => 'Two']);

        $this->withConfig(['mail' => ['chat_enabled' => false]], function () use ($member): void {
            $page = $this->notificationsOf($member);

            self::assertSame(['/mail/incoming'], $this->listed($page));
            self::assertSame('2', $page->querySelector('a.site-notifications__link[href="/mail/incoming"] .site-nav__badge')?->textContent);
            self::assertTrue($this->hasUnread($page));
        });
    }

    public function testTheStaffAreShownTheQueuesTheyLookAfter(): void
    {
        FunctionalUserFactory::create(['preg' => 0]);
        Fixture::insert('library_texts', ['name' => 'Waiting', 'premod' => 0]);
        Fixture::insert('download__files', ['name' => 'Waiting', 'type' => 3]);

        $page = $this->notificationsOf(FunctionalUserFactory::createSupervisor());

        self::assertEqualsCanonicalizing(['/admin/users?status=pending', '/library/premod', '/downloads/moderation'], $this->listed($page));
        self::assertTrue($this->hasUnread($page));
    }

    public function testAMemberIsNotShownTheQueuesOfTheStaff(): void
    {
        FunctionalUserFactory::create(['preg' => 0]);
        Fixture::insert('library_texts', ['name' => 'Waiting', 'premod' => 0]);
        Fixture::insert('download__files', ['name' => 'Waiting', 'type' => 3]);

        self::assertSame([], $this->listed($this->notificationsOf(FunctionalUserFactory::create())));
    }

    /**
     * The ban is a line of its own without a number on it, and still activates the unread marker in the header.
     */
    public function testABannedMemberIsShownWhereTheBanIs(): void
    {
        $member = FunctionalUserFactory::create();
        Fixture::insert('cms_ban_users', ['user_id' => $member->id, 'ban_time' => time() + 3600, 'ban_reason' => 'Spam']);

        $page = $this->notificationsOf($member);

        self::assertSame(['/profile/' . $member->id . '/bans'], $this->listed($page));
        self::assertTrue($this->hasUnread($page));
    }

    public function testTheNewEntriesInTheGuestbookOfAMemberAreCounted(): void
    {
        $member = FunctionalUserFactory::create();
        $guest = FunctionalUserFactory::create()->id;
        $entry = static fn(int $author): int => Fixture::insert('comments', [
            'subject_type' => 'profile_guestbook',
            'subject_id'   => $member->id,
            'user_id'      => $author,
            'text'         => '<p>Hello</p>',
            'author_name'  => 'Somebody',
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
        $seen = $entry($guest);
        Fixture::insert('profile__guestbook_reads', ['user_id' => $member->id, 'seen_comment_id' => $seen]);
        $entry($guest);
        $entry($guest);
        // The owner's own entry is never unread.
        $entry($member->id);

        $page = $this->notificationsOf($member);

        self::assertSame(['/profile/' . $member->id . '/guestbook'], $this->listed($page));
        self::assertSame('2', $page->querySelector('a.site-notifications__link .site-nav__badge')?->textContent);
        self::assertTrue($this->hasUnread($page));
    }

    public function testTheUnreadCommentsOnThePhotosOfAMemberAreCounted(): void
    {
        $member = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $member->id, 'access' => 4]);
        Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $member->id, 'unread_comments' => 1]);

        $page = $this->notificationsOf($member);

        self::assertSame(['/album/top/my-comments'], $this->listed($page));
        self::assertSame('1', $page->querySelector('a.site-notifications__link .site-nav__badge')?->textContent);
        self::assertTrue($this->hasUnread($page));
    }

    public function testTheUnreadTopicsOfTheForumAreShownToAMemberWhoAskedForThem(): void
    {
        Fixture::insert('forum_topic', ['name' => 'Unread', 'last_post_date' => time()]);

        $asked = FunctionalUserFactory::create(['notification_settings' => json_encode(['show_forum_unread' => true])]);
        $notAsked = FunctionalUserFactory::create();

        self::assertSame(['/forum/?act=new'], $this->listed($this->notificationsOf($asked)));
        self::assertSame([], $this->listed($this->notificationsOf($notAsked)));
    }

    private function notificationsOf(User $user): HTMLDocument
    {
        $response = $this->handleRequest('/notifications', cookies: $this->actingAs($user));

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return list<string> Where the lines of the list lead.
     */
    private function listed(HTMLDocument $page): array
    {
        $links = [];

        foreach ($page->querySelectorAll('a.site-notifications__link') as $link) {
            $links[] = (string) $link->getAttribute('href');
        }

        return $links;
    }

    private function hasUnread(HTMLDocument $page): bool
    {
        $bell = $page->querySelector('[data-site-notifications]');
        self::assertNotNull($bell);

        // The bell shows the number up to 9 and "9+" above it; the full number is in its label and in the account menu.
        $unread = $page->querySelector('[data-site-notifications].site-topbar__bell--unread') !== null;
        $shown = $page->querySelector('[data-site-notifications] [data-site-notifications-count-label]:not([hidden])')?->textContent;
        $count = $page->querySelector('[data-site-account] a[href="/notifications/"] .site-nav__badge:not([hidden])')?->textContent;
        self::assertSame($unread, $count !== null);
        self::assertSame($unread, $shown !== null);
        if ($count !== null) {
            self::assertStringEndsWith(': ' . $count, (string) $bell->getAttribute('aria-label'));
            self::assertSame((int) $count > 9 ? '9+' : $count, $shown);
        }

        return $unread;
    }
}
