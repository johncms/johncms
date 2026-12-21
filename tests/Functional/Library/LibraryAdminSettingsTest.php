<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The settings of the library in the panel: the form shows what is configured, only whoever
 * manages the settings of the site gets there, and the switch is gone from the settings of the
 * system.
 *
 * Saving writes config/autoload/system.local.php, so it is covered by the test of the use case
 * rather than here.
 */
final class LibraryAdminSettingsTest extends FunctionalTestCase
{
    public function testTheFormShowsTheConfiguredSwitch(): void
    {
        $owner = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, CorePermissions::ADMIN_SETTINGS_MANAGE]);

        foreach ([true, false] as $enabled) {
            $content = $this->withConfig(
                ['johncms' => ['mod_lib_comm' => $enabled]],
                fn (): string => (string) $this->handleRequest('/admin/library/settings', cookies: $this->actingAs($owner))->getContent()
            );

            self::assertSame($enabled, (bool) preg_match('~id="library-comments" checked~', $content));
        }
    }

    public function testAModeratorOfTheLibraryDoesNotChangeTheSettings(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, LibraryPermissions::MODERATE]);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest('/admin/library/settings', cookies: $this->actingAs($moderator))->getStatusCode());
        self::assertStringNotContainsString(
            'href="/admin/library/settings"',
            (string) $this->handleRequest('/admin/library', cookies: $this->actingAs($moderator))->getContent(),
            'The tabs offer no way there.'
        );
    }

    public function testTheSettingsOfTheSystemNoLongerHoldTheSwitch(): void
    {
        $content = (string) $this->handleRequest('/admin/settings', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

        self::assertStringNotContainsString('name="mod_lib_comm"', $content);
        self::assertStringContainsString('name="mod_album_comm"', $content);
    }
}
