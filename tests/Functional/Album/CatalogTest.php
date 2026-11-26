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
        $this->photo($owner->id, $public);
        $this->photo($owner->id, $private);
        $this->photo($owner->id, $private);
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        foreach (['' => [$owner->id, $man->id, $woman->id], '/boys' => [$man->id], '/girls' => [$woman->id]] as $filter => $expected) {
            $response = $this->handleRequest('/album/users' . $filter, cookies: $cookies);
            self::assertSame(200, $response->getStatusCode());
            $html = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            $links = $html->querySelectorAll('a.site-album-owner__name');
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
        $public = $this->photo($owner->id, $this->album($owner->id, AlbumAccess::Public->value));
        $closed = [
            $this->photo($owner->id, $this->album($owner->id, AlbumAccess::Password->value)),
            $this->photo($owner->id, $this->album($owner->id, 3)),
            $this->photo($owner->id, $this->album($owner->id, null)),
            $this->photo($owner->id, $this->album($owner->id, 5)),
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
        $expected = [];
        for ($index = 0; $index < 12; ++$index) {
            $expected[] = '/album/photo/' . $this->photo($owner->id, $public, $old);
        }
        $expected = array_reverse($expected);
        $this->photo($owner->id, $private, time());
        $this->photo($owner->id, $protected, time());

        foreach ([$owner, FunctionalUserFactory::create(), FunctionalUserFactory::createSupervisor()] as $viewer) {
            $cookies = $this->actingAs($viewer);
            $perPage = $viewer->config->kmess;
            $pages = [
                '/album'     => $expected,
                '/album/top' => array_slice($expected, 0, $perPage),
            ];
            if (count($expected) > $perPage) {
                $pages['/album/top?page=2'] = array_slice($expected, $perPage);
            }
            foreach ($pages as $url => $photos) {
                $response = $this->handleRequest($url, cookies: $cookies);
                self::assertSame(200, $response->getStatusCode());
                $html = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
                $links = $html->querySelectorAll('a.site-album-tile');
                self::assertSame(
                    $photos,
                    array_map(static fn ($link): string => $link->getAttribute('href'), iterator_to_array($links))
                );
            }
        }

        self::assertSame(0, $this->container()->get(RecentPublicPhotos::class)->count());
    }

    public function testCollectionFiltersAndRecentCutoffs(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = $this->album($owner->id, AlbumAccess::Public->value);
        $cookies = $this->actingAs($owner);
        $now = time();
        $addPhoto = static fn (array $attributes): int => Fixture::insert('cms_album_files', $attributes + [
            'album_id' => $album,
            'user_id'  => $owner->id,
        ]);

        $viewed = $addPhoto(['views' => 5, 'time' => $now - 3 * 86400 - 15]);
        $downloaded = $addPhoto(['downloads' => 5, 'time' => $now - 3 * 86400 + 15]);
        $liked = $addPhoto(['vote_plus' => 5]);
        $disliked = $addPhoto(['vote_minus' => 5]);
        $commented = $addPhoto(['comm_count' => 1, 'unread_comments' => 1]);
        foreach ([$commented => $now - 86400 + 15, $viewed => $now - 86400 - 15] as $photo => $timestamp) {
            Fixture::insert('comments', [
                'subject_type' => 'album',
                'subject_id'   => $photo,
                'user_id'      => $owner->id,
                'created_at'   => gmdate('Y-m-d H:i:s', $timestamp),
            ]);
        }
        self::assertSame(1, $this->container()->get(RecentPublicPhotos::class)->count());

        foreach ([
            'views'           => $viewed,
            'downloads'       => $downloaded,
            'votes'           => $liked,
            'worst'           => $disliked,
            'comments'        => $commented,
            'recent-comments' => $commented,
            'my-comments'     => $commented,
        ] as $filter => $expected) {
            $response = $this->handleRequest('/album/top/' . $filter, cookies: $cookies);
            self::assertSame(200, $response->getStatusCode());
            $html = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            $tiles = $html->querySelectorAll('a.site-album-tile');
            self::assertCount(1, $tiles, $filter);
            self::assertSame('/album/photo/' . $expected, $tiles->item(0)->getAttribute('href'));
        }

        $empty = $this->handleRequest('/album/top/my-comments', cookies: $this->actingAs(FunctionalUserFactory::create()));
        self::assertSame(200, $empty->getStatusCode());
        self::assertStringContainsString('site-album-empty', (string) $empty->getContent());
    }

    public function testChangingAlbumVisibilityInvalidatesTheRecentPhotoCount(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = $this->album($owner->id, AlbumAccess::Public->value);
        $this->photo($owner->id, $album, time());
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

    private function photo(int $owner, int $album, int $time = 0): int
    {
        return Fixture::insert('cms_album_files', [
            'user_id'  => $owner,
            'album_id' => $album,
            'time'     => $time,
            'views'    => 1,
        ]);
    }
}
