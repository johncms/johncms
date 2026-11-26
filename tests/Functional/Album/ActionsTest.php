<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Illuminate\Database\Capsule\Manager as Capsule;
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

        self::assertSame(303, $make('Twentieth')->getStatusCode());
        self::assertSame(422, $make('Twenty-first')->getStatusCode());
        self::assertSame(20, Album::query()->where('user_id', $owner->id)->count());
    }

    public function testDeletionRequiresConfirmationAndRemovesThePhotosRelatedRecords(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $photo = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id]);
        foreach (['cms_album_views', 'cms_album_downloads', 'cms_album_votes'] as $table) {
            Fixture::insert($table, ['file_id' => $photo, 'user_id' => $owner->id]);
        }
        Fixture::insert('comments', [
            'subject_type' => 'album',
            'subject_id'   => $photo,
            'user_id'      => $owner->id,
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
        $cookies = $this->actingAs($owner);
        $albumUrl = '/album/' . $album;
        $photoAction = '/album/photo/' . $photo . '/delete';
        $albumAction = $albumUrl . '/delete';

        foreach ([$photoAction, $albumAction] as $action) {
            self::assertSame(404, $this->handleRequest($action, cookies: $cookies)->getStatusCode());
            $unconfirmed = $this->handleRequest(uri: $action, method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
            self::assertSame(409, $unconfirmed->getStatusCode());
            $withoutToken = $this->handleRequest(uri: $action, method: 'POST', parameters: ['confirmed' => '1'], cookies: $cookies);
            self::assertGreaterThanOrEqual(400, $withoutToken->getStatusCode());
        }
        self::assertTrue(AlbumPhoto::query()->whereKey($photo)->exists());

        $response = $this->handleRequest(
            uri: $photoAction,
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1']),
            cookies: $cookies,
        );
        self::assertSame(303, $response->getStatusCode());
        self::assertSame($albumUrl, $response->headers->get('Location'));
        self::assertFalse(AlbumPhoto::query()->whereKey($photo)->exists());
        foreach (['cms_album_views', 'cms_album_downloads', 'cms_album_votes'] as $table) {
            self::assertFalse(Capsule::table($table)->where('file_id', $photo)->exists());
        }
        self::assertFalse(Capsule::table('comments')->where('subject_type', 'album')->where('subject_id', $photo)->exists());
        self::assertStringContainsString('data-toast="success"', (string) $this->handleRequest($albumUrl, cookies: $cookies)->getContent());

        $otherPhoto = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id]);
        $response = $this->handleRequest(
            uri: $albumAction,
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1']),
            cookies: $cookies,
        );
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/album/user/' . $owner->id, $response->headers->get('Location'));
        self::assertFalse(Album::query()->whereKey($album)->exists());
        self::assertFalse(AlbumPhoto::query()->whereKey($otherPhoto)->exists());
    }

    public function testPhotoNeighborsHaveTheirOwnAddressesAndPageDoesNotSelectAPhoto(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $first = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'description' => 'Oldest fixture']);
        $second = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'description' => 'Middle fixture']);
        $third = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'description' => 'Newest fixture']);
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        $url = '/album/photo/' . $second;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $response = $this->handleRequest($url, cookies: $cookies);
            self::assertSame(200, $response->getStatusCode());
            $html = (string) $response->getContent();
            self::assertStringContainsString('Middle fixture', $html);
            self::assertStringNotContainsString('Newest fixture', $html);
            self::assertStringContainsString('href="/album/photo/' . $third . '" rel="prev"', $html);
            self::assertStringContainsString('href="/album/photo/' . $first . '" rel="next"', $html);
        }
        $outOfRange = $this->handleRequest($url . '?page=300', cookies: $cookies);
        self::assertSame(302, $outOfRange->getStatusCode());
        self::assertSame($url . '#comments', $outOfRange->headers->get('Location'));
        self::assertSame(1, Capsule::table('cms_album_views')->where('file_id', $second)->count());
        self::assertSame(0, Capsule::table('cms_album_views')->whereIn('file_id', [$first, $third])->count());
    }

    public function testProfilePhotoActionIsAConfirmedPostOfTheAlbumOwner(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $photo = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id]);
        $url = '/album/photo/' . $photo;
        $cookies = $this->actingAs($owner);
        $legacy = $this->handleRequest($url . '?profile=1', cookies: $cookies);
        self::assertSame(200, $legacy->getStatusCode());
        self::assertStringNotContainsString('data-toast="success"', (string) $legacy->getContent());
        self::assertSame(404, $this->handleRequest($url . '/profile', cookies: $cookies)->getStatusCode());

        $unconfirmed = $this->handleRequest(uri: $url . '/profile', method: 'POST', parameters: $this->withCsrfToken(), cookies: $cookies);
        self::assertSame(409, $unconfirmed->getStatusCode());
        $forbidden = $this->handleRequest(
            uri: $url . '/profile',
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1']),
            cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()),
        );
        self::assertSame(403, $forbidden->getStatusCode());
    }

    public function testPhotoManagementReturnsToTheSamePhotoAndAlbumOrderingIsStable(): void
    {
        $owner = FunctionalUserFactory::create();
        $first = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4, 'sort' => 0, 'name' => 'First']);
        $photo = Fixture::insert('cms_album_files', ['album_id' => $first, 'user_id' => $owner->id]);
        $cookies = $this->actingAs($owner);
        $url = '/album/photo/' . $photo;

        $form = $this->handleRequest($url . '/move', cookies: $cookies);
        self::assertSame(200, $form->getStatusCode());
        self::assertStringNotContainsString('<select', (string) $form->getContent());
        $second = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4, 'sort' => 0, 'name' => 'Second']);
        foreach (['/edit' => ['description' => 'Updated image'], '/move' => ['al' => $second]] as $action => $data) {
            $response = $this->handleRequest(
                uri: $url . $action,
                method: 'POST',
                parameters: $this->withCsrfToken($data),
                cookies: $cookies,
            );
            self::assertSame(303, $response->getStatusCode());
            self::assertSame($url, $response->headers->get('Location'));
        }
        self::assertSame($second, AlbumPhoto::query()->findOrFail($photo)->album_id);

        $response = $this->handleRequest(
            uri: '/album/' . $second . '/move-up',
            method: 'POST',
            parameters: $this->withCsrfToken(),
            cookies: $cookies,
        );
        self::assertSame('/album/user/' . $owner->id . '#album-' . $second, $response->headers->get('Location'));
        self::assertSame(1, Album::query()->findOrFail($second)->sort);
        self::assertSame(2, Album::query()->findOrFail($first)->sort);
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
