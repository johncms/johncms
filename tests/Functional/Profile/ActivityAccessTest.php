<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Auth\Authorization\RolePermission;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class ActivityAccessTest extends FunctionalTestCase
{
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

    public static function activitySources(): iterable
    {
        yield 'messages' => ['', ForumPermissions::VIEW, ForumPermissions::DELETED_VIEW];
        yield 'topics' => ['/topics', ForumPermissions::VIEW, ForumPermissions::DELETED_VIEW];
        yield 'guestbook entries' => ['/comments', GuestbookPermissions::VIEW, GuestbookPermissions::ADMIN_CLUB_VIEW];
    }
}
