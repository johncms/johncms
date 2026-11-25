<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Models\AlbumVote;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class ActionsTest extends FunctionalTestCase
{
    public function testMembershipBanAlsoAppliesToDirectManagementRequests(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $photo = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id]);
        Fixture::insert('cms_ban_users', ['user_id' => $owner->id, 'ban_type' => 1, 'ban_time' => time() + 3600]);
        $cookies = $this->actingAs($owner);

        foreach ([
            '/album/' . $album . '/move-up',
            '/album/' . $album . '/delete',
            '/album/photo/' . $photo . '/edit',
            '/album/photo/' . $photo . '/move',
            '/album/photo/' . $photo . '/delete',
        ] as $url) {
            $response = $this->handleRequest(
                uri: $url,
                method: 'POST',
                parameters: $this->withCsrfToken(['confirmed' => '1']),
                cookies: $cookies,
            );
            self::assertSame(403, $response->getStatusCode(), $url);
        }

        self::assertTrue(Album::query()->whereKey($album)->exists());
        self::assertTrue(AlbumPhoto::query()->whereKey($photo)->exists());
    }

    public function testTheTwentyFirstAlbumCannotBeCreatedByPostingDirectly(): void
    {
        $owner = FunctionalUserFactory::create();
        for ($i = 0; $i < 19; $i++) {
            Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        }
        $cookies = $this->actingAs($owner);
        $url = '/album/user/' . $owner->id . '/create';

        $make = fn (string $name) => $this->handleRequest(
            uri: $url,
            method: 'POST',
            parameters: $this->withCsrfToken(['name' => $name, 'access' => '4']),
            cookies: $cookies,
        );

        self::assertSame(200, $make('Twentieth')->getStatusCode());
        self::assertSame(422, $make('Twenty-first')->getStatusCode());
        self::assertSame(20, Album::query()->where('user_id', $owner->id)->count());
    }

    public function testVotingRequiresPhotoAccessAndCanOnlyBeDoneOnce(): void
    {
        $owner = FunctionalUserFactory::create(['postforum' => 6, 'datereg' => time() - 4 * 86400]);
        $viewer = FunctionalUserFactory::create(['postforum' => 6, 'datereg' => time() - 4 * 86400]);
        $access = [
            AlbumAccess::Public->value,
            AlbumAccess::Private->value,
            AlbumAccess::Password->value,
        ];
        $photos = [];
        foreach ($access as $mode) {
            $album = Fixture::insert('cms_album_cat', [
                'user_id'  => $owner->id,
                'access'   => $mode,
                'password' => $mode === AlbumAccess::Password->value ? password_hash('album-password', PASSWORD_DEFAULT) : null,
            ]);
            $photos[$mode] = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id]);
        }

        $cookies = $this->actingAs($viewer);
        $top = $this->handleRequest('/album/top', cookies: $cookies);
        self::assertStringNotContainsString('/vote/plus', (string) $top->getContent());

        foreach ([AlbumAccess::Private, AlbumAccess::Password] as $mode) {
            $url = '/album/photo/' . $photos[$mode->value] . '/vote/plus';
            $response = $this->handleRequest(uri: $url, method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
            self::assertSame(403, $response->getStatusCode());
        }
        self::assertSame(0, AlbumVote::query()->count());

        $public = $photos[AlbumAccess::Public->value];
        $photoUrl = '/album/photo/' . $public;
        $voteUrl = $photoUrl . '/vote/plus';
        $page = $this->handleRequest($photoUrl, cookies: $cookies);
        self::assertStringContainsString('action="' . $voteUrl . '"', (string) $page->getContent());
        $response = $this->handleRequest(uri: $voteUrl, method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame($photoUrl, $response->headers->get('Location'));

        $second = $this->handleRequest(uri: $photoUrl . '/vote/minus', method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
        self::assertSame(403, $second->getStatusCode());
        self::assertSame(1, AlbumVote::query()->count());
        $photo = AlbumPhoto::query()->findOrFail($public);
        self::assertSame(1, $photo->vote_plus);
        self::assertSame(0, $photo->vote_minus);

        $page = $this->handleRequest($photoUrl, cookies: $cookies);
        self::assertStringNotContainsString('action="' . $voteUrl . '"', (string) $page->getContent());
    }
}
