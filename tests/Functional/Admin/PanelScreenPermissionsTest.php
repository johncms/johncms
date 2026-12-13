<?php

declare(strict_types=1);

namespace Tests\Functional\Admin;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Admin\Application\Services\AdminPermissions;
use Johncms\Modules\Consent\Application\Services\ConsentPermissions;
use Johncms\Modules\Contacts\Application\Services\ContactsPermissions;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * admin.access is the entrance of the panel and nothing more: each screen asks a permission of its
 * own on top of it, so the right to enter can be given to the moderator of a single module.
 */
final class PanelScreenPermissionsTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function screenProvider(): iterable
    {
        yield 'users'         => ['/admin/users', CorePermissions::USERS_VIEW];
        yield 'ip search'     => ['/admin/ip-search', CorePermissions::USERS_ORIGIN_VIEW];
        yield 'ip whois'      => ['/admin/ip-whois', CorePermissions::USERS_ORIGIN_VIEW];
        yield 'bans'          => ['/admin/bans', CorePermissions::USERS_BANS_VIEW];
        yield 'ads'           => ['/admin/ads', AdminPermissions::ADS_MANAGE];
        yield 'smilies'       => ['/admin/emoticons', AdminPermissions::SMILIES_MANAGE];
        yield 'forum'         => ['/admin/forum', ForumPermissions::SECTIONS_MANAGE];
        yield 'contacts'      => ['/admin/contacts', ContactsPermissions::MANAGE];
        yield 'consents'      => ['/admin/consents', ConsentPermissions::MANAGE];
        yield 'cookie banner' => ['/admin/cookie-banner', ConsentPermissions::MANAGE];
    }

    #[DataProvider('screenProvider')]
    public function testEnteringThePanelDoesNotOpenTheScreen(string $uri, string $permission): void
    {
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);

        $response = $this->handleRequest($uri, cookies: $this->actingAs($staff));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode(), $uri);
    }

    #[DataProvider('screenProvider')]
    public function testThePermissionOfTheScreenOpensIt(string $uri, string $permission): void
    {
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, $permission]);

        $response = $this->handleRequest($uri, cookies: $this->actingAs($staff));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $uri);
    }

    #[DataProvider('screenProvider')]
    public function testThePermissionOfTheScreenDoesNotOpenThePanel(string $uri, string $permission): void
    {
        $outsider = FunctionalUserFactory::createWithPermissions([$permission]);

        $response = $this->handleRequest($uri, cookies: $this->actingAs($outsider));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode(), $uri);
    }

    /**
     * The settings of the site lived in a nested group whose own middleware asked only for the
     * settings; the gate of the panel is asked of it now like of every other page.
     */
    public function testTheSettingsOfTheSiteAskTheEntranceToo(): void
    {
        $owner = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_SETTINGS_MANAGE]);

        $response = $this->handleRequest('/admin/settings', cookies: $this->actingAs($owner));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    /**
     * The menu draws only the lines whose screens the visitor may open.
     */
    public function testTheMenuOfTheEntranceAloneLeadsNowhereItCannotGo(): void
    {
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);

        $body = (string) $this->handleRequest('/admin', cookies: $this->actingAs($staff))->getContent();

        self::assertStringContainsString('href="/admin/comments"', $body);
        foreach (['/admin/users', '/admin/ip-search', '/admin/bans', '/admin/forum', '/admin/ads', '/admin/contacts', '/admin/consents', '/admin/emoticons', '/admin/settings', '/admin/maintenance'] as $url) {
            self::assertStringNotContainsString('href="' . $url . '"', $body, $url);
        }
    }

    public function testTheSignInScreenOfThePanelOpensForAGuest(): void
    {
        $response = $this->handleRequest('/admin/login');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }
}
