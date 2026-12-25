<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\RolePermission;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class ActivityAccessTest extends FunctionalTestCase
{
    public function testTheAccountLinksDirectlyToActivityAndShowsOnlyUnreadMail(): void
    {
        $owner = FunctionalUserFactory::create(['komm' => 7]);
        $sender = FunctionalUserFactory::create();
        $cookies = $this->actingAs($owner);
        $profileUrl = '/profile/' . $owner->id;

        $response = $this->handleRequest('/profile/account', cookies: $cookies);
        self::assertSame(200, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        self::assertNotNull($page->querySelector('.site-profile__figures a[href="' . $profileUrl . '/activity"]'));
        self::assertNotNull($page->querySelector('.site-profile__figures a[href="' . $profileUrl . '/activity/comments"]'));
        self::assertSame('7', $page->querySelector('.site-profile__figures > div:last-child dd')?->textContent);
        self::assertNull($page->querySelector('a[href="/mail"] .badge'));
        self::assertNull($page->querySelector('a[href="/mail/files"], a[href="/mail/blocklist"]'));
        self::assertSame(404, $this->handleRequest($profileUrl . '/statistics/', cookies: $cookies)->getStatusCode());

        $this->container()->get(DialogRepositoryInterface::class)->append($sender->id, $owner->id, 'Unread mail', time());
        RolePermission::query()->whereIn('permission', [ForumPermissions::VIEW, GuestbookPermissions::VIEW])->delete();

        $response = $this->handleRequest('/profile/account', cookies: $cookies);
        self::assertSame(200, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        self::assertCount(1, $page->querySelectorAll('a[href="/mail"]'));
        $unread = $page->querySelector('a[href="/mail"] .badge');
        self::assertNotNull($unread);
        self::assertStringEndsWith('1', trim($unread->textContent));
        self::assertNull($page->querySelector('.site-profile__figures a'));
    }

    #[DataProvider('activitySources')]
    public function testActivityRequiresTheSourcePermission(string $suffix, string $permission, string $moderationPermission): void
    {
        $owner = FunctionalUserFactory::create();
        $visitor = FunctionalUserFactory::createWithPermissions([$moderationPermission]);
        $cookies = $this->actingAs($visitor);
        $url = '/profile/' . $owner->id . '/activity' . $suffix;

        self::assertSame(200, $this->handleRequest($url, cookies: $cookies)->getStatusCode());

        RolePermission::query()->where('permission', '=', $permission)->delete();

        self::assertSame(403, $this->handleRequest($url, cookies: $cookies)->getStatusCode());
    }

    public function testMessagesInHiddenTopicsRequirePermissionToViewDeletedContent(): void
    {
        $owner = FunctionalUserFactory::create();
        $section = Fixture::insert('forum_sections', ['name' => 'Discussion', 'slug' => 'discussion']);
        $topic = Fixture::insert('forum_topic', [
            'section_id' => $section,
            'name'       => 'Hidden topic',
            'slug'       => 'hidden-topic',
            'deleted'    => 1,
        ]);
        Fixture::insert('forum_messages', [
            'topic_id' => $topic,
            'user_id'  => $owner->id,
            'date'     => time(),
            'text'     => 'Message inside the hidden topic',
            'deleted'  => 0,
        ]);
        $url = '/profile/' . $owner->id . '/activity';

        $memberPage = $this->handleRequest($url, cookies: $this->actingAs($owner));
        self::assertSame(200, $memberPage->getStatusCode());
        self::assertStringNotContainsString('Message inside the hidden topic', (string) $memberPage->getContent());

        $moderator = FunctionalUserFactory::createWithPermissions([ForumPermissions::DELETED_VIEW]);
        $moderatorPage = $this->handleRequest($url, cookies: $this->actingAs($moderator));
        self::assertSame(200, $moderatorPage->getStatusCode());
        self::assertStringContainsString('Message inside the hidden topic', (string) $moderatorPage->getContent());
        self::assertStringContainsString('site-profile-entry--hidden', (string) $moderatorPage->getContent());
    }

    public function testTheProfileCountsForumPostsAsItsStatisticsDo(): void
    {
        $owner = FunctionalUserFactory::create(['postforum' => 50]);
        $section = Fixture::insert('forum_sections', ['name' => 'Discussion', 'slug' => 'discussion']);
        $topic = Fixture::insert('forum_topic', ['section_id' => $section, 'name' => 'Topic', 'slug' => 'topic']);
        foreach ([0, 0, 1] as $deleted) {
            Fixture::insert('forum_messages', [
                'topic_id' => $topic,
                'user_id'  => $owner->id,
                'date'     => time(),
                'text'     => 'Message',
                'deleted'  => $deleted,
            ]);
        }

        self::assertSame(['2', '2'], $this->forumFigures($owner->id, $this->actingAs($owner)));

        $moderator = FunctionalUserFactory::createWithPermissions([ForumPermissions::DELETED_VIEW]);
        self::assertSame(['3', '3'], $this->forumFigures($owner->id, $this->actingAs($moderator)));
    }

    /**
     * @param array<string, string> $cookies
     * @return array<int, string> The figure under the name and the one of the statistics.
     */
    private function forumFigures(int $userId, array $cookies): array
    {
        $response = $this->handleRequest('/profile/' . $userId, cookies: $cookies);
        self::assertSame(200, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        return array_map(static fn (?string $figure): string => trim((string) $figure), [
            $page->querySelector('.site-profile__figures > div:nth-child(2) dd')?->textContent,
            $page->querySelector('.site-profile__sections .site-profile__figure-link[href="/profile/' . $userId . '/activity"]')?->lastChild?->textContent,
        ]);
    }

    public function testActivityLinksToTheCanonicalForumPaths(): void
    {
        $owner = FunctionalUserFactory::create();
        $group = Fixture::insert('forum_sections', ['name' => 'Public forum', 'slug' => 'public-forum']);
        $section = Fixture::insert('forum_sections', ['name' => 'Discussion', 'slug' => 'discussion', 'parent' => $group]);
        $topic = Fixture::insert('forum_topic', [
            'section_id' => $section,
            'name'       => 'Forum activity',
            'slug'       => 'forum-activity',
            'user_id'    => $owner->id,
        ]);
        Fixture::insert('forum_messages', [
            'topic_id' => $topic,
            'user_id'  => $owner->id,
            'date'     => time(),
            'text'     => 'First visible message',
        ]);

        $cookies = $this->actingAs($owner);
        foreach (['', '/topics'] as $suffix) {
            $response = $this->handleRequest('/profile/' . $owner->id . '/activity' . $suffix, cookies: $cookies, catch: false);
            self::assertSame(200, $response->getStatusCode());
            $page = (string) $response->getContent();
            self::assertStringContainsString('href="/forum/public-forum/"', $page);
            self::assertStringContainsString('href="/forum/public-forum/discussion/"', $page);
            self::assertStringContainsString('href="/forum/public-forum/discussion/forum-activity-' . $topic . '/"', $page);
            self::assertStringContainsString('First visible message', $page);
            self::assertStringContainsString(d__('profile', 'Guestbook entries'), $page);
        }
    }

    public function testProfileActivityPreviewAppliesSourceVisibilityBeforeTheLimit(): void
    {
        $owner = FunctionalUserFactory::create();
        $section = Fixture::insert('forum_sections', ['name' => 'Discussion preview', 'slug' => 'discussion-preview']);
        $publicTopic = Fixture::insert('forum_topic', [
            'section_id' => $section, 'name' => 'Public preview topic', 'slug' => 'public-preview-topic', 'user_id' => $owner->id,
        ]);
        $hiddenTopic = Fixture::insert('forum_topic', [
            'section_id' => $section, 'name' => 'Hidden preview topic', 'slug' => 'hidden-preview-topic', 'deleted' => 1,
        ]);
        $now = time();
        for ($i = 0; $i < 5; ++$i) {
            Fixture::insert('forum_messages', [
                'topic_id' => $publicTopic, 'user_id' => $owner->id, 'date' => $now - 60 - $i, 'text' => 'Public activity sample ' . $i,
            ]);
        }
        Fixture::insert('forum_messages', [
            'topic_id' => $hiddenTopic, 'user_id' => $owner->id, 'date' => $now, 'text' => 'Hidden activity sample', 'deleted' => 0,
        ]);
        Fixture::insert('guest', [
            'adm' => 1, 'user_id' => $owner->id, 'time' => $now + 1, 'text' => 'Admin club activity sample',
        ]);

        $url = '/profile/' . $owner->id;
        $member = $this->handleRequest($url, cookies: $this->actingAs($owner));
        self::assertSame(200, $member->getStatusCode());
        $memberPage = (string) $member->getContent();
        self::assertSame(5, substr_count($memberPage, 'site-profile-feed__row"'));
        self::assertStringContainsString('Public activity sample 4', $memberPage);
        self::assertStringNotContainsString('Hidden activity sample', $memberPage);
        self::assertStringNotContainsString('Admin club activity sample', $memberPage);

        $moderator = FunctionalUserFactory::createWithPermissions([ForumPermissions::DELETED_VIEW, GuestbookPermissions::ADMIN_CLUB_VIEW]);
        $staff = $this->handleRequest($url, cookies: $this->actingAs($moderator));
        self::assertSame(200, $staff->getStatusCode());
        $staffPage = (string) $staff->getContent();
        self::assertStringContainsString('site-profile-feed__row--hidden', $staffPage);
        self::assertStringContainsString('Hidden activity sample', $staffPage);
        self::assertStringContainsString('Admin club activity sample', $staffPage);
        self::assertStringNotContainsString('Public activity sample 4', $staffPage);

        RolePermission::query()->whereIn('permission', [ForumPermissions::VIEW, GuestbookPermissions::VIEW])->delete();
        $closed = $this->handleRequest($url, cookies: $this->actingAs($moderator));
        self::assertSame(200, $closed->getStatusCode());
        self::assertStringNotContainsString('activity sample', (string) $closed->getContent());
    }

    public function testActivityQueriesDoNotGrowWithTheNumberOfTopics(): void
    {
        $owner = FunctionalUserFactory::create();
        $cookies = $this->actingAs($owner);
        $url = '/profile/' . $owner->id . '/activity/topics';
        $this->insertTopicForActivity($owner->id, 0);
        $this->handleRequest($url, cookies: $cookies);
        $connection = Capsule::connection();
        $connection->enableQueryLog();
        try {
            $connection->flushQueryLog();
            self::assertSame(200, $this->handleRequest($url, cookies: $cookies)->getStatusCode());
            $initial = count($connection->getQueryLog());

            for ($i = 1; $i <= 6; ++$i) {
                $this->insertTopicForActivity($owner->id, $i);
            }

            $connection->flushQueryLog();
            self::assertSame(200, $this->handleRequest($url, cookies: $cookies)->getStatusCode());
            self::assertSame($initial, count($connection->getQueryLog()));
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }
    }

    private function insertTopicForActivity(int $authorId, int $index): void
    {
        $section = Fixture::insert('forum_sections', ['name' => 'Section ' . $index, 'slug' => 'section-' . $index]);
        $topic = Fixture::insert('forum_topic', [
            'section_id' => $section, 'name' => 'Topic ' . $index, 'slug' => 'topic-' . $index, 'user_id' => $authorId,
        ]);
        Fixture::insert('forum_messages', ['topic_id' => $topic, 'user_id' => $authorId, 'date' => time(), 'text' => 'First post']);
    }

    public static function activitySources(): iterable
    {
        yield 'messages' => ['', ForumPermissions::VIEW, ForumPermissions::DELETED_VIEW];
        yield 'topics' => ['/topics', ForumPermissions::VIEW, ForumPermissions::DELETED_VIEW];
        yield 'guestbook entries' => ['/comments', GuestbookPermissions::VIEW, GuestbookPermissions::ADMIN_CLUB_VIEW];
    }
}
