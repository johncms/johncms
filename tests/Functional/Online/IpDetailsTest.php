<?php

declare(strict_types=1);

namespace Tests\Functional\Online;

use Tests\Functional\FunctionalTestCase;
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
        self::assertStringContainsString('127.0.0.1', $panelContent);
        self::assertStringNotContainsString('<html', $panelContent);
        self::assertStringContainsString('no-store', $panel->headers->get('Cache-Control') ?? '');
        self::assertStringContainsString($panelContent, (string) $page->getContent());
    }
}
