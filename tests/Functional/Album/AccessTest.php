<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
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

        Album::query()->whereKey($second)->update(['password' => password_hash('changed-password', PASSWORD_DEFAULT)]);
        self::assertStringContainsString('name="password"', (string) $this->handleRequest($secondUrl, cookies: $cookies)->getContent());
        self::assertStringContainsString('action="' . $firstUrl . '/lock"', (string) $this->handleRequest($firstUrl, cookies: $cookies)->getContent());

        $closed = $this->handleRequest(uri: $firstUrl . '/lock', method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
        self::assertSame(303, $closed->getStatusCode());
        self::assertSame($firstUrl, $closed->headers->get('Location'));
        self::assertStringContainsString('name="password"', (string) $this->handleRequest($firstUrl, cookies: $cookies)->getContent());
    }

    public function testAnAlbumPasswordNeverReturnsInTheEditForm(): void
    {
        $owner = FunctionalUserFactory::create();
        $cookies = $this->actingAs($owner);
        $create = '/album/user/' . $owner->id . '/create';
        $this->handleRequest(
            uri: $create,
            method: 'POST',
            parameters: $this->withCsrfToken(['name' => 'Protected', 'access' => '2', 'password' => 'my-password']),
            cookies: $cookies,
        );
        $album = Album::query()->where('user_id', $owner->id)->firstOrFail();
        self::assertNotNull($album->password);
        self::assertTrue(password_verify('my-password', $album->password));
        $url = '/album/' . $album->id . '/edit';

        $form = (string) $this->handleRequest($url, cookies: $cookies)->getContent();
        self::assertStringNotContainsString($album->password, $form);
        self::assertStringNotContainsString('my-password', $form);

        $invalid = $this->handleRequest(
            uri: $url,
            method: 'POST',
            parameters: $this->withCsrfToken(['name' => 'Protected', 'access' => '2', 'password' => 'never-disclose-this']),
            cookies: $cookies,
        );
        self::assertSame(422, $invalid->getStatusCode());
        self::assertStringNotContainsString('never-disclose-this', (string) $invalid->getContent());

        $this->handleRequest(
            uri: $url,
            method: 'POST',
            parameters: $this->withCsrfToken(['name' => 'Renamed', 'access' => '2', 'password' => '']),
            cookies: $cookies,
        );
        $updated = $album->fresh();
        self::assertSame('Renamed', $updated->name);
        self::assertSame($album->password, $updated->password);
    }

    public function testAlbumPasswordAttemptsAreLimitedAcrossAccountsFromOneAddress(): void
    {
        $owner = FunctionalUserFactory::create();
        [$album] = $this->createAlbum($owner->id, AlbumAccess::Password, 'correct-password');
        $viewer = $this->actingAs(FunctionalUserFactory::create());
        $url = '/album/' . $album;

        for ($i = 0; $i < 10; $i++) {
            $response = $this->handleRequest(
                uri: $url,
                method: 'POST',
                parameters: $this->withCsrfToken(['password' => 'incorrect']),
                server: ['REMOTE_ADDR' => '192.0.2.10'],
                cookies: $viewer,
            );
            self::assertSame(422, $response->getStatusCode());
        }

        $anotherViewer = $this->actingAs(FunctionalUserFactory::create());
        $response = $this->handleRequest(
            uri: $url,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'correct-password']),
            server: ['REMOTE_ADDR' => '192.0.2.10'],
            cookies: $anotherViewer,
        );
        self::assertSame(429, $response->getStatusCode());
    }

    public function testLegacyPasswordMigrationPreservesOnlyUsablePasswords(): void
    {
        $user = FunctionalUserFactory::create();
        $hash = password_hash('already-hashed', PASSWORD_DEFAULT);
        $legacy = Fixture::insert('cms_album_cat', ['user_id' => $user->id, 'access' => 2, 'password' => 'legacy']);
        $preserved = Fixture::insert('cms_album_cat', ['user_id' => $user->id, 'access' => 2, 'password' => $hash]);
        $public = Fixture::insert('cms_album_cat', ['user_id' => $user->id, 'access' => 4, 'password' => 'unused']);

        $migration = require ROOT_PATH . 'modules/johncms/album/migrations/2026_11_25_200122_hash_album_passwords.php';
        $migration->bind($this->container()->get(SchemaInterface::class), $this->container()->get(ConnectionInterface::class));
        $migration->up();

        $stored = Album::query()->findOrFail($legacy)->password;
        self::assertNotNull($stored);
        self::assertTrue(password_verify('legacy', $stored));
        self::assertSame($hash, Album::query()->findOrFail($preserved)->password);
        self::assertNull(Album::query()->findOrFail($public)->password);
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
            'password' => $password === null ? null : password_hash($password, PASSWORD_DEFAULT),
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
