<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Auth\Authorization\RolePermission;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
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

    public static function activitySources(): iterable
    {
        yield 'messages' => ['', ForumPermissions::VIEW, ForumPermissions::DELETED_VIEW];
        yield 'topics' => ['/topics', ForumPermissions::VIEW, ForumPermissions::DELETED_VIEW];
        yield 'guestbook entries' => ['/comments', GuestbookPermissions::VIEW, GuestbookPermissions::ADMIN_CLUB_VIEW];
    }
}
