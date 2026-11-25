<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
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
        self::assertLessThan(500, $denied->getStatusCode());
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
        [$album, $photo] = $this->createAlbum($owner->id, AlbumAccess::Password, 'album-test-password');
        $cookies = $this->actingAs(FunctionalUserFactory::create());
        $albumUrl = '/album/' . $album;
        $photoUrl = '/album/photo/' . $photo;

        $locked = $this->handleRequest($photoUrl, cookies: $cookies);
        self::assertStringContainsString('name="password"', (string) $locked->getContent());
        self::assertStringNotContainsString('Album photo fixture', (string) $locked->getContent());

        $wrong = $this->handleRequest(
            uri: $albumUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'other-password']),
            cookies: $cookies,
        );
        self::assertStringContainsString('name="password"', (string) $wrong->getContent());

        $this->handleRequest(
            uri: $albumUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'album-test-password']),
            cookies: $cookies,
        );
        $unlocked = $this->handleRequest($photoUrl, cookies: $cookies);
        self::assertSame(200, $unlocked->getStatusCode());
        self::assertStringContainsString('Album photo fixture', (string) $unlocked->getContent());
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
