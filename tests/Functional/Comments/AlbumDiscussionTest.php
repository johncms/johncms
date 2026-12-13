<?php

declare(strict_types=1);

namespace Tests\Functional\Comments;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The discussion of a photo: what the albums add to the comments of the core.
 */
final class AlbumDiscussionTest extends FunctionalTestCase
{
    private User $owner;

    private int $photoId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = FunctionalUserFactory::create();
        $this->photoId = $this->photo(access: 4);
    }

    public function testACommentOfSomebodyElseMarksThePhotoUnreadUntilTheOwnerOpensIt(): void
    {
        $this->postForm($this->url(), ['text' => '<p>Nice</p>'], FunctionalUserFactory::create());
        self::assertSame(1, (int) Capsule::table('cms_album_files')->where('id', $this->photoId)->value('unread_comments'));
        self::assertSame(1, (int) Capsule::table('cms_album_files')->where('id', $this->photoId)->value('comm_count'));

        $redirect = $this->handleRequest($this->url(), cookies: $this->actingAs($this->owner));
        self::assertSame('/album/photo/' . $this->photoId . '#comments', $redirect->headers->get('Location'));
        $this->handleRequest('/album/photo/' . $this->photoId, cookies: $this->actingAs($this->owner));

        self::assertSame(0, (int) Capsule::table('cms_album_files')->where('id', $this->photoId)->value('unread_comments'));
    }

    public function testTheOwnerOfThePhotoDeletesTheCommentsUnderIt(): void
    {
        $id = $this->comment(FunctionalUserFactory::create()->id);

        $this->postForm($this->url() . '/delete', ['comment_id' => $id, 'confirmed' => '1'], $this->owner);

        self::assertFalse(Capsule::table('comments')->where('id', $id)->exists());
    }

    public function testAPrivateAlbumHasNoDiscussionForAStranger(): void
    {
        $private = $this->photo(access: 1);

        $response = $this->handleRequest('/album/photo/' . $private . '/comments', cookies: $this->actingAs(FunctionalUserFactory::create()));

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testDisabledDiscussionsAreHiddenAcrossTheModule(): void
    {
        $owner = $this->actingAs($this->owner);
        $reader = FunctionalUserFactory::createWithPermissions([AlbumPermissions::COMMENTS_ALWAYS_VIEW]);
        $photoUrl = '/album/photo/' . $this->photoId;
        $this->comment($reader->id);

        $this->withConfig(['johncms' => ['mod_album_comm' => false]], function () use ($owner, $reader, $photoUrl): void {
            $index = (string) $this->handleRequest('/album', cookies: $owner)->getContent();
            self::assertStringNotContainsString('/album/top/recent-comments', $index);
            $page = (string) $this->handleRequest($photoUrl, cookies: $owner)->getContent();
            self::assertStringNotContainsString('id="comments"', $page);
            self::assertSame(404, $this->handleRequest($this->url(), cookies: $owner)->getStatusCode());
            self::assertSame(404, $this->handleRequest('/album/top/recent-comments', cookies: $owner)->getStatusCode());

            $page = (string) $this->handleRequest($photoUrl, cookies: $this->actingAs($reader))->getContent();
            self::assertStringContainsString('id="comments"', $page);
            self::assertStringContainsString('A comment', $page);
        });
    }

    public function testCommentPermalinkReturnsFromPasswordPromptToTheCommentPage(): void
    {
        $photo = $this->photo(2, 'album-password');
        Capsule::table('cms_album_files')->where('id', $photo)->update(['description' => "Photo caption\nDetails"]);
        $viewer = FunctionalUserFactory::create();
        $cookies = $this->actingAs($viewer);
        $perPage = $viewer->config->kmess;
        for ($i = 0; $i < $perPage; $i++) {
            $this->comment($viewer->id, $photo);
        }
        $comment = $this->comment($viewer->id, $photo);

        $url = '/album/photo/' . $photo;
        $permalink = $url . '/comments/comment/' . $comment;
        $unlockUrl = $url . '?comment=' . $comment;
        $response = $this->handleRequest($permalink, cookies: $cookies);
        self::assertSame($unlockUrl, $response->headers->get('Location'));
        self::assertStringContainsString('action="' . $unlockUrl . '"', (string) $this->handleRequest($unlockUrl, cookies: $cookies)->getContent());

        $wrong = $this->handleRequest(
            uri: $unlockUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'wrong']),
            cookies: $cookies,
        );
        self::assertSame(422, $wrong->getStatusCode());
        $right = $this->handleRequest(
            uri: $unlockUrl,
            method: 'POST',
            parameters: $this->withCsrfToken(['password' => 'album-password']),
            cookies: $cookies,
        );
        self::assertSame(303, $right->getStatusCode());
        self::assertSame($unlockUrl, $right->headers->get('Location'));
        self::assertSame($permalink, $this->handleRequest($unlockUrl, cookies: $cookies)->headers->get('Location'));
        self::assertSame($url . '?page=2#comment-' . $comment, $this->handleRequest($permalink, cookies: $cookies)->headers->get('Location'));
        $page = $this->handleRequest($url . '?page=2', cookies: $cookies);
        self::assertStringContainsString('id="comment-' . $comment . '"', (string) $page->getContent());
        $fragment = $this->handleRequest($url . '?page=2', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], cookies: $cookies);
        self::assertSame(200, $fragment->getStatusCode());
        self::assertStringContainsString('<title>Photo caption', (string) $fragment->getContent());

        $otherComment = $this->comment($viewer->id);
        self::assertSame(404, $this->handleRequest($url . '/comments/comment/' . $otherComment, cookies: $cookies)->getStatusCode());
    }

    public function testTheOwnerOnTheirIgnoreListKeepsTheIgnoredOut(): void
    {
        $ignored = FunctionalUserFactory::create();
        Fixture::insert('cms_contact', ['user_id' => $this->owner->id, 'from_id' => $ignored->id, 'ban' => 1, 'time' => time()]);

        $this->postForm($this->url(), ['text' => '<p>Hello</p>'], $ignored);

        self::assertSame(0, Capsule::table('comments')->where('subject_type', 'album')->count());
    }

    public function testDeletingThePhotoDeletesItsComments(): void
    {
        $id = $this->comment(FunctionalUserFactory::create()->id);

        $this->postForm('/album/photo/' . $this->photoId . '/delete', ['confirmed' => '1'], $this->owner);

        self::assertFalse(Capsule::table('cms_album_files')->where('id', $this->photoId)->exists());
        self::assertFalse(Capsule::table('comments')->where('id', $id)->exists());
    }

    public function testTheTopOfRecentCommentsReadsTheCommentsOfTheCore(): void
    {
        $this->comment(FunctionalUserFactory::create()->id);

        $page = (string) $this->handleRequest('/album/top/recent-comments', cookies: $this->actingAs($this->owner))->getContent();

        self::assertStringContainsString('/album/photo/' . $this->photoId, $page);
    }

    public function testTheOldCommentsMoveIntoTheCore(): void
    {
        $db = $this->container()->get(ConnectionInterface::class);
        $db->execute(
            'CREATE TEMPORARY TABLE cms_album_comments (id INTEGER NOT NULL PRIMARY KEY, sub_id INTEGER NOT NULL, time INTEGER NOT NULL,'
            . ' user_id INTEGER NOT NULL, text TEXT NOT NULL, reply TEXT NOT NULL, attributes TEXT NOT NULL)'
        );
        try {
            $db->execute(
                'INSERT INTO cms_album_comments (id, sub_id, time, user_id, text, reply, attributes) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [1, $this->photoId, 1_700_000_000, $this->owner->id, '<p>Old</p>', '', serialize(['author_name' => 'Old'])]
            );

            $migration = require ROOT_PATH . 'modules/johncms/album/migrations/2026_11_14_170921_move_comments_to_core.php';
            $migration->bind($this->container()->get(SchemaInterface::class), $db);
            $migration->up();
        } finally {
            $db->execute(Capsule::connection()->getDriverName() === 'sqlite' ? 'DROP TABLE cms_album_comments' : 'DROP TEMPORARY TABLE cms_album_comments');
        }

        self::assertSame(['<p>Old</p>'], Capsule::table('comments')->where('subject_type', 'album')->pluck('text')->all());
        self::assertSame(1, (int) Capsule::table('cms_album_files')->where('id', $this->photoId)->value('comm_count'));
    }

    private function url(): string
    {
        return '/album/photo/' . $this->photoId . '/comments';
    }

    private function photo(int $access, ?string $password = null): int
    {
        $albumId = Fixture::insert('cms_album_cat', [
            'user_id'  => $this->owner->id,
            'name'     => 'An album',
            'access'   => $access,
            'password' => $password !== null ? password_hash($password, PASSWORD_DEFAULT) : null,
        ]);

        return Fixture::insert('cms_album_files', [
            'user_id'  => $this->owner->id,
            'album_id' => $albumId,
            'img_name' => 'photo.jpg',
            'tmb_name' => 'photo_tmb.jpg',
        ]);
    }

    private function comment(int $userId, ?int $photo = null): int
    {
        return Fixture::insert('comments', [
            'subject_type' => 'album',
            'subject_id'   => $photo ?? $this->photoId,
            'user_id'      => $userId,
            'text'         => '<p>A comment</p>',
            'author_name'  => 'Author',
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
