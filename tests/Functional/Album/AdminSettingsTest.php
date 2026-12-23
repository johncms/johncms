<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Auth\Authorization\CorePermissions;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * Saving writes config/autoload/system.local.php, so it is covered by the test of the use case
 * rather than here.
 */
final class AdminSettingsTest extends FunctionalTestCase
{
    private const string URL = '/admin/album/settings';

    public function testTheFormShowsTheConfiguredSwitch(): void
    {
        $owner = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, CorePermissions::ADMIN_SETTINGS_MANAGE]);

        foreach ([true, false] as $enabled) {
            $content = $this->withConfig(
                ['johncms' => ['mod_album_comm' => $enabled]],
                fn (): string => (string) $this->handleRequest(self::URL, cookies: $this->actingAs($owner))->getContent()
            );

            self::assertSame($enabled, (bool) preg_match('~id="album-comments" checked~', $content));
            self::assertStringContainsString('href="' . self::URL . '"', $content, 'The menu leads to the page.');
        }
    }

    public function testOnlyWhoeverManagesTheSettingsGetsThere(): void
    {
        $staff = $this->actingAs(FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]));

        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest(self::URL, cookies: $staff)->getStatusCode());
        self::assertStringNotContainsString('href="' . self::URL . '"', (string) $this->handleRequest('/admin/', cookies: $staff)->getContent());
    }

    public function testTheSettingsOfTheSystemNoLongerHoldTheSwitch(): void
    {
        $content = (string) $this->handleRequest('/admin/settings', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

        self::assertStringNotContainsString('name="mod_album_comm"', $content);
    }
}
