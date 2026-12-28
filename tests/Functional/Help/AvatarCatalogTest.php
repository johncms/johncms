<?php

declare(strict_types=1);

namespace Tests\Functional\Help;

use Johncms\Users\UserImages;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\AvatarCatalogFixture;
use Tests\Support\FunctionalUserFactory;

/**
 * What the members see of the catalogue: the sets that are switched on and hold something.
 */
final class AvatarCatalogTest extends FunctionalTestCase
{
    private const int USER_ID = 2_000_000_021;

    private AvatarCatalogFixture $avatars;

    protected function setUp(): void
    {
        parent::setUp();
        $this->avatars = new AvatarCatalogFixture($this->container());
    }

    protected function tearDown(): void
    {
        $this->avatars->cleanUp();
        $this->container()->get(UserImages::class)->deleteAvatar(self::USER_ID);
        parent::tearDown();
    }

    public function testHiddenAndEmptySetsAreNotShown(): void
    {
        $this->avatars->set('Visible set', 1);
        $hidden = $this->avatars->set('Hidden set', 1, false);
        $this->avatars->set('Empty set');

        $page = (string) $this->handleRequest('/help/avatars/')->getContent();

        self::assertStringContainsString('Visible set', $page);
        self::assertStringNotContainsString('Hidden set', $page);
        self::assertStringNotContainsString('Empty set', $page);
        self::assertSame(404, $this->handleRequest('/help/avatars/' . $hidden->id . '/')->getStatusCode());
    }

    public function testAnAvatarOfAHiddenSetCannotBeChosen(): void
    {
        $hidden = $this->avatars->set('Hidden set', 1, false);
        $avatar = $this->avatars->catalog->getAvatars($hidden->id)->firstOrFail();
        $user = FunctionalUserFactory::create(['id' => self::USER_ID]);

        $response = $this->postForm('/help/avatars/' . $hidden->id . '/set/' . $avatar->id . '/', [], $user);

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($this->container()->get(UserImages::class)->hasAvatar(self::USER_ID));
    }

    public function testAnEmptyCatalogueIsNotOffered(): void
    {
        $user = FunctionalUserFactory::create(['id' => self::USER_ID]);
        $profile = '/profile/' . self::USER_ID . '/edit';
        $cookies = $this->actingAs($user);

        self::assertStringNotContainsString('href="/help/avatars/"', (string) $this->handleRequest($profile, cookies: $cookies)->getContent());
        self::assertStringNotContainsString('href="/help/avatars/"', (string) $this->handleRequest('/help/')->getContent());

        $this->avatars->set('Cats', 1);

        self::assertStringContainsString('href="/help/avatars/"', (string) $this->handleRequest($profile, cookies: $cookies)->getContent());
        self::assertStringContainsString('href="/help/avatars/"', (string) $this->handleRequest('/help/')->getContent());
    }
}
