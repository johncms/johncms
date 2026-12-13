<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\SystemRole;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The downloads in the panel ask what every page of the panel asks — admin.access — and the
 * permission of the module on top. Entering the panel opens none of its other screens, so a
 * moderator of the downloads sees their section and not the users, the bans or the advertisement.
 */
final class DownloadsAdminSectionTest extends FunctionalTestCase
{
    public function testAModeratorOfTheDownloadsOpensTheSection(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, DownloadsPermissions::MODERATE]);

        $response = $this->handleRequest('/admin/downloads', cookies: $this->actingAs($moderator));
        $body = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('href="/admin/downloads"', $body, 'The line of the menu.');
        self::assertStringNotContainsString('href="/admin/users"', $body);
        self::assertStringNotContainsString('href="/admin/bans"', $body);
        self::assertStringNotContainsString('href="/admin/ads"', $body);
    }

    /**
     * The built-in role is given what its work needs: the entrance and the section, nothing more.
     */
    public function testTheModeratorRoleOfTheDownloadsWorksInTheSection(): void
    {
        $moderator = FunctionalUserFactory::create([], [SystemRole::DownloadsModerator->value]);

        $response = $this->handleRequest('/admin/downloads', cookies: $this->actingAs($moderator));
        $body = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringNotContainsString('href="/admin/users"', $body);
        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->handleRequest('/admin/forum', cookies: $this->actingAs($moderator))->getStatusCode()
        );
    }

    public function testThePermissionOfTheModuleDoesNotOpenThePanel(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([DownloadsPermissions::MODERATE]);

        $response = $this->handleRequest('/admin/downloads', cookies: $this->actingAs($moderator));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    /**
     * Entering the panel is not managing the downloads: the line of the menu is not shown, and the
     * section refuses.
     */
    public function testEnteringThePanelIsNotEnough(): void
    {
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);

        $section = $this->handleRequest('/admin/downloads', cookies: $this->actingAs($staff));
        $dashboard = (string) $this->handleRequest('/admin', cookies: $this->actingAs($staff))->getContent();

        self::assertSame(Response::HTTP_FORBIDDEN, $section->getStatusCode());
        self::assertStringNotContainsString('href="/admin/downloads"', $dashboard);
    }

    public function testAMemberIsRefused(): void
    {
        $member = FunctionalUserFactory::create();

        $response = $this->handleRequest('/admin/downloads', cookies: $this->actingAs($member));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testAGuestIsSentToTheSignInOfThePanel(): void
    {
        $response = $this->handleRequest('/admin/downloads');

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/admin/login', $response->headers->get('Location'));
    }
}
