<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Dom\HTMLDocument;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class AlbumSectionTest extends FunctionalTestCase
{
    public function testProfileCountsOnlyPublicAlbumsAndAccountCountsAllPhotos(): void
    {
        $owner = FunctionalUserFactory::create();
        $visitor = FunctionalUserFactory::create();
        $moderator = FunctionalUserFactory::createSupervisor();
        $this->createAlbum($owner->id, AlbumAccess::Public, 10);
        $this->createAlbum($owner->id, AlbumAccess::Private, 4);
        $this->createAlbum($owner->id, AlbumAccess::Password, 1);

        $preview = $this->container()->get(AlbumPhotoRepositoryInterface::class)->getPublicByOwner($owner->id, 4);
        self::assertCount(4, $preview);
        foreach ($preview as $photo) {
            self::assertSame(AlbumAccess::Public->value, $photo->album->access);
        }

        $albumUrl = '/album/user/' . $owner->id;
        foreach ([$owner, $visitor, $moderator] as $viewer) {
            $profile = $this->handleRequest('/profile/' . $owner->id, cookies: $this->actingAs($viewer));
            self::assertSame(200, $profile->getStatusCode());
            $page = HTMLDocument::createFromString((string) $profile->getContent(), LIBXML_NOERROR);
            $count = $page->querySelector('.site-profile__sections a[href="' . $albumUrl . '"] small');
            self::assertNotNull($count);
            self::assertStringContainsString('10', $count->textContent);
        }

        $account = $this->handleRequest('/profile/account', cookies: $this->actingAs($owner));
        self::assertSame(200, $account->getStatusCode());
        $page = HTMLDocument::createFromString((string) $account->getContent(), LIBXML_NOERROR);
        $count = $page->querySelector('a[href="' . $albumUrl . '"] .counter');
        self::assertNotNull($count);
        self::assertSame('15', trim($count->textContent));
    }

    public function testOpeningAProfileDoesNotClearAnUnlockedAlbumPassword(): void
    {
        $owner = FunctionalUserFactory::create();
        $visitor = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', [
            'user_id' => $owner->id,
            'access' => AlbumAccess::Password->value,
            'password' => password_hash('preview-test-password', PASSWORD_DEFAULT),
        ]);
        $cookies = $this->actingAs($visitor);
        $albumUrl = '/album/' . $album;

        $locked = $this->handleRequest($albumUrl, cookies: $cookies);
        self::assertStringContainsString('name="password"', (string) $locked->getContent());
        $unlocked = $this->handleRequest(
            uri: $albumUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'preview-test-password']),
            cookies: $cookies,
        );
        self::assertStringNotContainsString('name="password"', (string) $unlocked->getContent());

        $profile = $this->handleRequest('/profile/' . $owner->id, cookies: $cookies);
        self::assertSame(200, $profile->getStatusCode());
        $reopened = $this->handleRequest($albumUrl, cookies: $cookies);
        self::assertSame(200, $reopened->getStatusCode());
        self::assertStringNotContainsString('name="password"', (string) $reopened->getContent());
    }

    private function createAlbum(int $userId, AlbumAccess $access, int $count): void
    {
        $album = Fixture::insert('cms_album_cat', ['user_id' => $userId, 'access' => $access->value]);

        for ($i = 0; $i < $count; ++$i) {
            Fixture::insert('cms_album_files', [
                'user_id'  => $userId,
                'album_id' => $album,
                'access'   => AlbumAccess::Public->value,
            ]);
        }
    }
}
