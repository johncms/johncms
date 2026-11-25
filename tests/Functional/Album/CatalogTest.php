<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Dom\HTMLDocument;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class CatalogTest extends FunctionalTestCase
{
    public function testAllOwnersIncludeThoseWithoutAGenderAndCountPhotosByAlbumVisibility(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'FirstOwner', 'sex' => '']);
        $man = FunctionalUserFactory::create(['name' => 'SecondOwner', 'sex' => 'm']);
        $woman = FunctionalUserFactory::create(['name' => 'ThirdOwner', 'sex' => 'f']);
        $hidden = FunctionalUserFactory::create(['sex' => '']);
        $public = $this->album($owner->id, AlbumAccess::Public->value);
        $private = $this->album($owner->id, AlbumAccess::Private->value);
        $this->album($man->id, AlbumAccess::Password->value);
        $this->album($woman->id, AlbumAccess::Public->value);
        $this->album($hidden->id, AlbumAccess::Private->value);
        $this->photo($owner->id, $public, AlbumAccess::Private->value);
        $this->photo($owner->id, $private, AlbumAccess::Public->value);
        $this->photo($owner->id, $private, AlbumAccess::Public->value);
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        foreach (['' => [$owner->id, $man->id, $woman->id], '/boys' => [$man->id], '/girls' => [$woman->id]] as $filter => $expected) {
            $response = $this->handleRequest('/album/users' . $filter, cookies: $cookies);
            self::assertSame(200, $response->getStatusCode());
            $html = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            $links = $html->querySelectorAll('a.site-user-row__name');
            $expectedLinks = array_map(static fn (int $id): string => '/album/user/' . $id, $expected);
            self::assertSame($expectedLinks, array_map(static fn ($link): string => $link->getAttribute('href'), iterator_to_array($links)));
        }

        $photos = $this->container()->get(AlbumPhotoRepositoryInterface::class);
        self::assertSame([$owner->id => 1], $photos->countByUsers([$owner->id], $hidden->id));
        self::assertSame([$owner->id => 3], $photos->countByUsers([$owner->id], $owner->id));
    }

    public function testTopViewsAndCommentExclusionsUseTheParentAlbum(): void
    {
        $owner = FunctionalUserFactory::create();
        $visitor = FunctionalUserFactory::create();
        $public = $this->photo($owner->id, $this->album($owner->id, AlbumAccess::Public->value), AlbumAccess::Private->value);
        $closed = [
            $this->photo($owner->id, $this->album($owner->id, AlbumAccess::Password->value), AlbumAccess::Public->value),
            $this->photo($owner->id, $this->album($owner->id, 3), AlbumAccess::Public->value),
            $this->photo($owner->id, $this->album($owner->id, null), AlbumAccess::Public->value),
            $this->photo($owner->id, $this->album($owner->id, 5), AlbumAccess::Public->value),
        ];

        $response = $this->handleRequest('/album/top/views', cookies: $this->actingAs($visitor));
        self::assertSame(200, $response->getStatusCode());
        $page = (string) $response->getContent();
        self::assertStringContainsString('href="/album/photo/' . $public . '"', $page);
        foreach ($closed as $photo) {
            self::assertStringNotContainsString('href="/album/photo/' . $photo . '"', $page);
        }

        $response = $this->handleRequest('/album/top/views', cookies: $this->actingAs($owner));
        $page = (string) $response->getContent();
        foreach ($closed as $photo) {
            self::assertStringContainsString('href="/album/photo/' . $photo . '"', $page);
        }

        $photos = $this->container()->get(AlbumPhotoRepositoryInterface::class);
        self::assertEqualsCanonicalizing($closed, $photos->getIdsClosedTo($visitor->id));
        self::assertSame([], $photos->getIdsClosedTo($owner->id));
    }

    public function testAlbumCreationRejectsAnUndefinedAccessMode(): void
    {
        $owner = FunctionalUserFactory::create();

        $this->handleRequest(
            uri: '/album/user/' . $owner->id . '/create',
            method: 'POST',
            parameters: $this->withCsrfToken(['name' => 'Undefined access', 'access' => '3']),
            cookies: $this->actingAs($owner),
        );

        self::assertFalse(Album::query()->where('user_id', $owner->id)->exists());
    }

    public function testNewPhotoFeedHasNoTimeOrRoleExceptions(): void
    {
        $owner = FunctionalUserFactory::create();
        $public = $this->album($owner->id, AlbumAccess::Public->value);
        $private = $this->album($owner->id, AlbumAccess::Private->value);
        $protected = $this->album($owner->id, AlbumAccess::Password->value);
        $old = time() - 7 * 86400;
        $first = $this->photo($owner->id, $public, AlbumAccess::Private->value, $old);
        $second = $this->photo($owner->id, $public, AlbumAccess::Private->value, $old);
        $this->photo($owner->id, $private, AlbumAccess::Public->value, time());
        $this->photo($owner->id, $protected, AlbumAccess::Public->value, time());

        foreach ([$owner, FunctionalUserFactory::create(), FunctionalUserFactory::createSupervisor()] as $viewer) {
            $cookies = $this->actingAs($viewer);
            foreach (['/album', '/album/top'] as $url) {
                $response = $this->handleRequest($url, cookies: $cookies);
                self::assertSame(200, $response->getStatusCode());
                $html = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
                $links = $html->querySelectorAll('a.site-album-tile');
                self::assertSame(
                    ['/album/photo/' . $second, '/album/photo/' . $first],
                    array_map(static fn ($link): string => $link->getAttribute('href'), iterator_to_array($links))
                );
            }
        }

        self::assertSame(0, $this->container()->get(RecentPublicPhotos::class)->count());
    }

    public function testChangingAlbumVisibilityInvalidatesTheRecentPhotoCount(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = $this->album($owner->id, AlbumAccess::Public->value);
        $this->photo($owner->id, $album, AlbumAccess::Private->value, time());
        $recent = $this->container()->get(RecentPublicPhotos::class);
        self::assertSame(1, $recent->cachedCount());

        $this->handleRequest(
            uri: '/album/' . $album . '/edit',
            method: 'POST',
            parameters: $this->withCsrfToken(['name' => 'Private album', 'access' => '1']),
            cookies: $this->actingAs($owner),
        );

        self::assertSame(0, $recent->count());
        self::assertSame(0, $recent->cachedCount());
    }

    private function album(int $owner, ?int $access): int
    {
        return Fixture::insert('cms_album_cat', ['user_id' => $owner, 'access' => $access]);
    }

    private function photo(int $owner, int $album, int $legacyAccess, int $time = 0): int
    {
        return Fixture::insert('cms_album_files', [
            'user_id'  => $owner,
            'album_id' => $album,
            'access'   => $legacyAccess,
            'time'     => $time,
            'views'    => 1,
        ]);
    }
}
