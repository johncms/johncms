<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Users\IpHistory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class UserOriginVisibilityTest extends FunctionalTestCase
{
    #[DataProvider('publicSurfaces')]
    public function testOriginIsVisibleOnlyForAccountsAtOrBelowTheVisitorLevel(string $route): void
    {
        $visitor = FunctionalUserFactory::createWithPermissions([CorePermissions::USERS_ORIGIN_VIEW], level: 30);
        $lastVisit = $route === '/online/history/' ? time() - 3600 : time();
        $visible = FunctionalUserFactory::createWithPermissions(
            permissions: [],
            attributes: [
                'name'         => 'VisibleOriginMember',
                'ip'           => ip2long('192.0.2.41'),
                'ip_via_proxy' => ip2long('198.51.100.41'),
                'browser'      => 'VisibleOriginBrowser',
                'lastdate'     => $lastVisit,
            ],
            level: 30,
        );
        $higher = FunctionalUserFactory::createWithPermissions(
            permissions: [],
            attributes: [
                'name'         => 'HigherOriginMember',
                'ip'           => ip2long('192.0.2.42'),
                'ip_via_proxy' => ip2long('198.51.100.42'),
                'browser'      => 'HigherOriginBrowser',
                'lastdate'     => $lastVisit,
            ],
            level: 40,
        );
        $cookies = $this->actingAs($visitor);

        $visiblePage = $this->handleRequest(str_replace('{id}', (string) $visible->id, $route), cookies: $cookies);
        self::assertSame(200, $visiblePage->getStatusCode());
        $markup = (string) $visiblePage->getContent();
        foreach (['VisibleOriginMember', '192.0.2.41', '198.51.100.41', 'VisibleOriginBrowser'] as $text) {
            self::assertStringContainsString($text, $markup);
        }

        $hiddenPage = $this->handleRequest(str_replace('{id}', (string) $higher->id, $route), cookies: $cookies);
        self::assertSame(200, $hiddenPage->getStatusCode());
        $markup = (string) $hiddenPage->getContent();
        self::assertStringContainsString('HigherOriginMember', $markup);
        foreach (['192.0.2.42', '198.51.100.42', 'HigherOriginBrowser'] as $text) {
            self::assertStringNotContainsString($text, $markup);
        }
    }

    public function testOnlyTheOwnerAndStaffAtOrAboveTheAccountLevelCanSeeIpHistory(): void
    {
        $owner = FunctionalUserFactory::createWithPermissions(permissions: [], level: 30);
        IpHistory::query()->create([
            'user_id'      => $owner->id,
            'ip'           => ip2long('192.0.2.43'),
            'ip_via_proxy' => 0,
            'time'         => time(),
        ]);
        $lower = FunctionalUserFactory::createWithPermissions([CorePermissions::USERS_ORIGIN_VIEW], level: 20);
        $peer = FunctionalUserFactory::createWithPermissions([CorePermissions::USERS_ORIGIN_VIEW], level: 30);
        $url = '/profile/' . $owner->id . '/ip-history';

        self::assertSame(403, $this->handleRequest($url, cookies: $this->actingAs($lower))->getStatusCode());
        foreach ([$peer, $owner] as $viewer) {
            $response = $this->handleRequest($url, cookies: $this->actingAs($viewer));
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('192.0.2.43', (string) $response->getContent());
        }
    }

    public static function publicSurfaces(): iterable
    {
        yield 'profile' => ['/profile/{id}'];
        yield 'community' => ['/community/users/'];
        yield 'online' => ['/online/'];
        yield 'history' => ['/online/history/'];
    }
}
