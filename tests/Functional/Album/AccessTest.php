<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Models\Album;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class AccessTest extends FunctionalTestCase
{
    #[DataProvider('guestRoutes')]
    public function testGuestsAndUnconfirmedAccountsCannotOpenTheSection(string $route): void
    {
        $pending = FunctionalUserFactory::create(['preg' => 0]);

        self::assertSame(404, $this->handleRequest($route)->getStatusCode());
        self::assertSame(404, $this->handleRequest($route, cookies: $this->actingAs($pending))->getStatusCode());
    }

    public function testPrivatePhotosAreVisibleToTheOwnerAndModerator(): void
    {
        $owner = FunctionalUserFactory::create();
        [$album, $photo] = $this->createAlbum($owner->id, AlbumAccess::Private);
        $visitor = $this->actingAs(FunctionalUserFactory::create());

        $list = $this->handleRequest('/album/user/' . $owner->id, cookies: $visitor);
        self::assertStringNotContainsString('href="/album/' . $album . '"', (string) $list->getContent());
        $denied = $this->handleRequest('/album/photo/' . $photo, cookies: $visitor);
        self::assertSame(403, $denied->getStatusCode());
        self::assertStringNotContainsString('Album photo fixture', (string) $denied->getContent());

        foreach ([$owner, FunctionalUserFactory::createSupervisor()] as $viewer) {
            $page = $this->handleRequest('/album/photo/' . $photo, cookies: $this->actingAs($viewer));
            self::assertSame(200, $page->getStatusCode());
            self::assertStringContainsString('Album photo fixture', (string) $page->getContent());
        }
    }

    public function testAnAlbumPasswordUnlocksThePhotoInTheSameSession(): void
    {
        $owner = FunctionalUserFactory::create();
        [, $photo] = $this->createAlbum($owner->id, AlbumAccess::Password, 'album-test-password');
        $cookies = $this->actingAs(FunctionalUserFactory::create());
        $photoUrl = '/album/photo/' . $photo;

        $locked = $this->handleRequest($photoUrl, cookies: $cookies);
        self::assertStringContainsString('action="' . $photoUrl . '"', (string) $locked->getContent());
        self::assertStringContainsString('name="password"', (string) $locked->getContent());
        self::assertStringNotContainsString('Album photo fixture', (string) $locked->getContent());

        $wrong = $this->handleRequest(
            uri: $photoUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'other-password']),
            cookies: $cookies,
        );
        self::assertSame(422, $wrong->getStatusCode());
        self::assertStringContainsString('name="password"', (string) $wrong->getContent());

        $redirect = $this->handleRequest(
            uri: $photoUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'album-test-password']),
            cookies: $cookies,
        );
        self::assertSame(303, $redirect->getStatusCode());
        self::assertSame($photoUrl, $redirect->headers->get('Location'));
        $unlocked = $this->handleRequest($photoUrl, cookies: $cookies);
        self::assertSame(200, $unlocked->getStatusCode());
        self::assertStringContainsString('Album photo fixture', (string) $unlocked->getContent());
    }

    public function testEachPasswordUnlockPersistsUntilLockedOrChanged(): void
    {
        $owner = FunctionalUserFactory::create();
        [$first] = $this->createAlbum($owner->id, AlbumAccess::Password, 'shared-password');
        [$second] = $this->createAlbum($owner->id, AlbumAccess::Password, 'shared-password');
        [$public] = $this->createAlbum($owner->id, AlbumAccess::Public);
        $cookies = $this->actingAs(FunctionalUserFactory::create());
        $firstUrl = '/album/' . $first;
        $secondUrl = '/album/' . $second;

        $unlock = fn (string $url) => $this->handleRequest(
            uri: $url,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'shared-password']),
            cookies: $cookies,
        );
        self::assertSame(303, $unlock($firstUrl)->getStatusCode());
        self::assertStringContainsString('name="password"', (string) $this->handleRequest($secondUrl, cookies: $cookies)->getContent());
        self::assertSame(303, $unlock($secondUrl)->getStatusCode());

        $this->handleRequest('/album/user/' . $owner->id, cookies: $cookies);
        $this->handleRequest('/album/' . $public, cookies: $cookies);
        foreach ([$firstUrl, $secondUrl] as $url) {
            self::assertStringContainsString('action="' . $url . '/lock"', (string) $this->handleRequest($url, cookies: $cookies)->getContent());
        }

        Album::query()->whereKey($second)->update(['password' => 'changed-password']);
        self::assertStringContainsString('name="password"', (string) $this->handleRequest($secondUrl, cookies: $cookies)->getContent());
        self::assertStringContainsString('action="' . $firstUrl . '/lock"', (string) $this->handleRequest($firstUrl, cookies: $cookies)->getContent());

        $closed = $this->handleRequest(uri: $firstUrl . '/lock', method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
        self::assertSame(303, $closed->getStatusCode());
        self::assertSame($firstUrl, $closed->headers->get('Location'));
        self::assertStringContainsString('name="password"', (string) $this->handleRequest($firstUrl, cookies: $cookies)->getContent());
    }

    public static function guestRoutes(): iterable
    {
        yield 'index' => ['/album'];
        yield 'owners' => ['/album/users'];
        yield 'top' => ['/album/top'];
    }

    /** @return array{int, int} */
    private function createAlbum(int $owner, AlbumAccess $access, ?string $password = null): array
    {
        $album = Fixture::insert('cms_album_cat', [
            'user_id'  => $owner,
            'name'     => 'Album fixture',
            'access'   => $access->value,
            'password' => $password,
        ]);
        $photo = Fixture::insert('cms_album_files', [
            'user_id'     => $owner,
            'album_id'    => $album,
            'access'      => $access->value,
            'description' => 'Album photo fixture',
        ]);

        return [$album, $photo];
    }
}
