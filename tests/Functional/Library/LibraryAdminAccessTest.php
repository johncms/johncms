<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\SystemRole;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The library in the panel asks what every page of the panel asks — admin.access — and the
 * permission of the module on top. Entering the panel opens none of its other screens, so a
 * moderator of the library sees their section and not the users, the bans or the advertisement.
 */
final class LibraryAdminAccessTest extends FunctionalTestCase
{
    public function testAModeratorOfTheLibraryOpensTheSection(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, LibraryPermissions::MODERATE]);

        $response = $this->handleRequest('/admin/library', cookies: $this->actingAs($moderator));
        $body = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('href="/admin/library"', $body, 'The line of the menu.');
        self::assertStringNotContainsString('href="/admin/users"', $body);
        self::assertStringNotContainsString('href="/admin/bans"', $body);
        self::assertStringNotContainsString('href="/admin/ads"', $body);
    }

    /**
     * The built-in role is given what its work needs: the entrance and the section, nothing more.
     */
    public function testTheModeratorRoleOfTheLibraryWorksInTheSection(): void
    {
        $moderator = FunctionalUserFactory::create([], [SystemRole::LibraryModerator->value]);

        $response = $this->handleRequest('/admin/library', cookies: $this->actingAs($moderator));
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
        $moderator = FunctionalUserFactory::createWithPermissions([LibraryPermissions::MODERATE]);

        $response = $this->handleRequest('/admin/library', cookies: $this->actingAs($moderator));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    /**
     * Entering the panel is not managing the library: the line of the menu is not shown, and the
     * section refuses.
     */
    public function testEnteringThePanelIsNotEnough(): void
    {
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);

        $section = $this->handleRequest('/admin/library', cookies: $this->actingAs($staff));
        $dashboard = (string) $this->handleRequest('/admin', cookies: $this->actingAs($staff))->getContent();

        self::assertSame(Response::HTTP_FORBIDDEN, $section->getStatusCode());
        self::assertStringNotContainsString('href="/admin/library"', $dashboard);
    }

    public function testAMemberIsRefused(): void
    {
        $member = FunctionalUserFactory::create();

        $response = $this->handleRequest('/admin/library', cookies: $this->actingAs($member));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testAGuestIsSentToTheSignInOfThePanel(): void
    {
        $response = $this->handleRequest('/admin/library');

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/admin/login', $response->headers->get('Location'));
    }
}
