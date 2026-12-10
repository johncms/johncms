<?php

declare(strict_types=1);

namespace Tests\Functional\Online;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class IpDetailsTest extends FunctionalTestCase
{
    private const URL = '/online/ip/details?ip=127.0.0.1';
    private const XHR = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    public function testTheDetailsRequirePermissionToViewVisitorOrigins(): void
    {
        $response = $this->handleRequest(uri: self::URL, server: self::XHR);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('data-site-ip-details-content', (string) $response->getContent());
    }

    public function testDetailsHaveBothAPanelAndAStandalonePage(): void
    {
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());
        $panel = $this->handleRequest(uri: self::URL, server: self::XHR, cookies: $cookies);
        $page = $this->handleRequest(uri: self::URL, cookies: $cookies);

        self::assertSame(200, $panel->getStatusCode());
        self::assertSame(200, $page->getStatusCode());
        $panelContent = (string) $panel->getContent();
        self::assertStringContainsString('data-site-ip-details-content', $panelContent);
        self::assertStringContainsString('data-copy-ip="127.0.0.1"', $panelContent);
        self::assertStringContainsString('href="/admin/ip-search?ip=127.0.0.1"', $panelContent);
        self::assertStringNotContainsString('<html', $panelContent);
        self::assertStringContainsString('no-store', $panel->headers->get('Cache-Control') ?? '');
        self::assertStringContainsString($panelContent, (string) $page->getContent());
    }

    public function testTheVisitorListsLinkToDetailsAndKeepCopyInsideThePanel(): void
    {
        $now = time();
        $ip = ip2long('203.0.113.42');
        FunctionalUserFactory::create(['ip' => $ip, 'lastdate' => $now]);
        FunctionalUserFactory::create(['ip' => $ip, 'lastdate' => $now - 3600]);
        Fixture::insert('cms_sessions', [
            'session_id' => str_repeat('b', 32),
            'ip'         => $ip,
            'lastdate'   => $now,
            'sestime'    => $now,
            'place'      => '/news',
        ]);
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        foreach (['/online/', '/online/guest/', '/online/history/'] as $path) {
            $response = $this->handleRequest($path, cookies: $cookies);
            $html = (string) $response->getContent();

            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('href="/online/ip/details?ip=203.0.113.42"', $html);
            self::assertStringContainsString('data-site-ip-details-open aria-controls="site-ip-details"', $html);
            self::assertStringContainsString('data-site-ip-details-panel', $html);
            self::assertStringNotContainsString('data-copy-ip=', $html);
        }
    }
}
