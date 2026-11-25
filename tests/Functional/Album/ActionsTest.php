<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Models\AlbumVote;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class ActionsTest extends FunctionalTestCase
{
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
