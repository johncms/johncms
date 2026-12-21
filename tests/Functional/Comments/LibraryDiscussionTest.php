<?php

declare(strict_types=1);

namespace Tests\Functional\Comments;

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The discussion of an article of the library: what the library adds to the comments of the core.
 */
final class LibraryDiscussionTest extends FunctionalTestCase
{
    private int $uploaderId;

    private int $articleId;

    private ?int $shelf = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uploaderId = FunctionalUserFactory::create()->id;
        $this->articleId = $this->article();
    }

    public function testAGuestReadsTheDiscussionUnderTheArticle(): void
    {
        $this->comment(FunctionalUserFactory::create()->id);

        $old = $this->handleRequest($this->url());
        $page = $this->handleRequest($this->articleUrl());

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $old->getStatusCode());
        self::assertSame($this->articleUrl() . '#comments', $old->headers->get('Location'));
        self::assertSame(Response::HTTP_OK, $page->getStatusCode());
        self::assertStringContainsString('A comment', (string) $page->getContent());
    }

    public function testAnArticleAwaitingModerationIsDiscussedByTheModeratorsOnly(): void
    {
        $hidden = $this->article(published: false);
        $url = '/library/shelf/article-' . $hidden . '/';

        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::create()))->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest('/library/article/' . $hidden . '/comments', cookies: $this->actingAs(FunctionalUserFactory::create()))->getStatusCode());
        self::assertStringContainsString('data-comment-form', (string) $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent());
    }

    public function testTheUploaderDeletesTheCommentsUnderTheirArticle(): void
    {
        $id = $this->comment(FunctionalUserFactory::create()->id);

        $this->postForm($this->url() . '/delete', ['comment_id' => $id, 'confirmed' => '1'], $this->uploaderId);

        self::assertFalse(Capsule::table('comments')->where('id', $id)->exists());
    }

    public function testTheBanOfTheLibraryClosesTheDiscussion(): void
    {
        $user = FunctionalUserFactory::create();
        Fixture::insert('cms_ban_users', ['user_id' => $user->id, 'ban_type' => 15, 'ban_time' => time() + 3600, 'ban_while' => time(), 'ban_reason' => 'Spam']);

        $this->postForm($this->url(), ['text' => '<p>Hello</p>'], $user);

        self::assertSame(0, Capsule::table('comments')->where('subject_type', 'library')->count());
    }

    public function testAnArticleWithItsCommentsSwitchedOffTakesNoNewOne(): void
    {
        $closed = $this->article(comments: false);
        $url = '/library/article/' . $closed . '/comments';
        $user = FunctionalUserFactory::create();

        $page = (string) $this->handleRequest('/library/shelf/article-' . $closed . '/', cookies: $this->actingAs($user))->getContent();
        $this->postForm($url, ['text' => '<p>Hello</p>'], $user);

        self::assertStringNotContainsString('data-comment-form', $page);
        self::assertSame(0, Capsule::table('comments')->where('subject_id', $closed)->count());
    }

    public function testTheSettingOfTheLibraryClosesEveryDiscussionAndKeepsWhatIsWritten(): void
    {
        $user = FunctionalUserFactory::create();
        $id = $this->comment($user->id);

        $page = $this->withConfig(['johncms' => ['mod_lib_comm' => false]], function () use ($user): string {
            $this->postForm('/library/article/' . $this->articleId . '/comments', ['text' => '<p>Late</p>'], $user);

            return (string) $this->handleRequest('/library/shelf/article-' . $this->articleId . '/', cookies: $this->actingAs($user))->getContent();
        });

        self::assertStringNotContainsString('data-comment-form', $page);
        self::assertSame([$id], array_map('intval', Capsule::table('comments')->where('subject_id', $this->articleId)->pluck('id')->all()));
    }

    public function testDeletingTheArticleDeletesItsComments(): void
    {
        $id = $this->comment(FunctionalUserFactory::create()->id);

        $this->postForm('/admin/library/articles/' . $this->articleId . '/delete', [], FunctionalUserFactory::createSupervisor());

        self::assertFalse(Capsule::table('library_texts')->where('id', $this->articleId)->exists());
        self::assertFalse(Capsule::table('comments')->where('id', $id)->exists());
    }

    public function testAnAnswerSentFromTheFormRecallsTheCommentItAnswers(): void
    {
        $answered = FunctionalUserFactory::create();
        $parent = $this->comment($answered->id);
        $author = FunctionalUserFactory::create();

        $this->postForm($this->url(), ['text' => '<p>An answer</p>', 'reply_to' => $parent], $author);
        $page = (string) $this->handleRequest($this->articleUrl(), cookies: $this->actingAs($author))->getContent();

        self::assertSame($parent, (int) Capsule::table('comments')->where('user_id', $author->id)->value('reply_to_id'));
        self::assertTrue(Capsule::table('notifications')->where('user_id', $answered->id)->where('module', 'comments')->exists());
        self::assertStringContainsString('data-comment-reply-to="' . $parent . '"', $page);
        self::assertStringContainsString('href="' . $this->url() . '/comment/' . $parent . '"', $page);
        self::assertStringContainsString('name="reply_to"', $page);
        // The notification reads as a sentence on the page of the notifications.
        $notifications = (string) $this->handleRequest('/notifications', cookies: $this->actingAs($answered))->getContent();
        self::assertStringContainsString($this->url() . '/comment/', $notifications);
        self::assertStringContainsString('An answer', $notifications);
    }

    public function testTheLiveListFollowsTheCountInTheCardOfTheArticle(): void
    {
        $this->comment(FunctionalUserFactory::create()->id);

        $page = (string) $this->handleRequest($this->articleUrl())->getContent();
        $live = (string) $this->handleRequest($this->articleUrl(), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'])->getContent();

        self::assertStringContainsString('data-live-list-region="comments-stat"', $page);
        self::assertStringContainsString('data-live-list-region="comments-stat"', $live);
        self::assertStringNotContainsString('<html', $live);
    }

    public function testTheCommentsPageAndTheTextPartDoNotMeet(): void
    {
        // Long enough for three pages of text.
        $paragraphs = '';
        foreach (['first', 'second', 'third'] as $part) {
            $paragraphs .= '<p>' . $part . ' ' . str_repeat('word ', 1300) . '</p>';
        }
        Capsule::table('library_texts')->where('id', $this->articleId)->update(['text' => $paragraphs]);
        $this->comment(FunctionalUserFactory::create()->id);

        $second = (string) $this->handleRequest($this->articleUrl() . '?part=2')->getContent();
        $last = (string) $this->handleRequest($this->articleUrl() . '?part=3')->getContent();
        $sent = $this->postForm($this->url(), ['text' => '<p>From the end</p>'], FunctionalUserFactory::create());

        self::assertStringContainsString('<p>second ', $second);
        self::assertStringNotContainsString('<p>first ', $second);
        // The discussion is under the last page, and a page of the text leads to it.
        self::assertStringNotContainsString('data-comment-form', $second);
        self::assertStringContainsString('href="' . $this->articleUrl() . '?part=3#comments"', $second);
        self::assertStringContainsString('A comment', $last);
        // An action in the discussion comes back to the page of the text it was taken on.
        self::assertStringStartsWith($this->articleUrl() . '?part=3', (string) $sent->headers->get('Location'));

        // A later page of the discussion joins the page of the text in the query.
        for ($i = 0; $i < 30; $i++) {
            $this->comment(FunctionalUserFactory::create()->id);
        }
        $later = $this->postForm($this->url(), ['text' => '<p>Late</p>'], FunctionalUserFactory::create());
        self::assertMatchesRegularExpression('#^' . preg_quote($this->articleUrl(), '#') . '\?part=3&page=\d+\#comment-\d+$#', (string) $later->headers->get('Location'));
    }

    public function testAPageOfTheTextKeepsNoPageOfTheDiscussion(): void
    {
        $paragraphs = '';
        foreach (['first', 'second', 'third'] as $part) {
            $paragraphs .= '<p>' . $part . ' ' . str_repeat('word ', 1300) . '</p>';
        }
        Capsule::table('library_texts')->where('id', $this->articleId)->update(['text' => $paragraphs]);
        // A guest reads ten comments a page: two pages of the discussion.
        for ($i = 0; $i < 11; $i++) {
            $this->comment(FunctionalUserFactory::create()->id);
        }
        $url = $this->articleUrl();

        $last = HTMLDocument::createFromString((string) $this->handleRequest($url . '?part=3&page=2')->getContent(), LIBXML_NOERROR);
        $parts = array_map(
            static fn(Element $link): string => (string) $link->getAttribute('href'),
            iterator_to_array($last->querySelectorAll('.site-lib-text__parts a[href]')),
        );

        self::assertNotEmpty($parts);
        foreach ($parts as $href) {
            self::assertStringNotContainsString('page=', $href, 'The page of the discussion is not carried to another page of the text.');
        }
        self::assertStringEndsWith($url . '?part=3&page=2', (string) $last->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        // A page of the text that has no discussion does not take a page of it.
        $fromFirst = $this->handleRequest($url . '?page=2');
        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $fromFirst->getStatusCode());
        self::assertSame($url, $fromFirst->headers->get('Location'));
        self::assertSame($url . '?part=2', $this->handleRequest($url . '?part=2&page=2')->headers->get('Location'));

        $second = HTMLDocument::createFromString((string) $this->handleRequest($url . '?part=2')->getContent(), LIBXML_NOERROR);
        self::assertStringEndsWith($url . '?part=2', (string) $second->querySelector('link[rel="canonical"]')?->getAttribute('href'));
        $first = HTMLDocument::createFromString((string) $this->handleRequest($url)->getContent(), LIBXML_NOERROR);
        self::assertStringEndsWith($url, (string) $first->querySelector('link[rel="canonical"]')?->getAttribute('href'));
    }

    public function testTheOldCommentsMoveIntoTheCore(): void
    {
        $db = $this->container()->get(ConnectionInterface::class);
        $db->execute(
            'CREATE TEMPORARY TABLE cms_library_comments (id INTEGER NOT NULL PRIMARY KEY, sub_id INTEGER NOT NULL, time INTEGER NOT NULL,'
            . ' user_id INTEGER NOT NULL, text TEXT NOT NULL, reply TEXT NOT NULL, attributes TEXT NOT NULL)'
        );
        try {
            $db->execute(
                'INSERT INTO cms_library_comments (id, sub_id, time, user_id, text, reply, attributes) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [1, $this->articleId, 1_700_000_000, $this->uploaderId, '<p>Old</p>', '<p>Reply</p>', serialize(['author_name' => 'Old', 'reply_id' => $this->uploaderId, 'reply_name' => 'Owner', 'reply_time' => 1_700_000_500])]
            );

            $migration = require ROOT_PATH . 'modules/johncms/library/migrations/2026_11_14_170308_move_comments_to_core.php';
            $migration->bind($this->container()->get(SchemaInterface::class), $db);
            $migration->up();
        } finally {
            $db->execute(Capsule::connection()->getDriverName() === 'sqlite' ? 'DROP TABLE cms_library_comments' : 'DROP TEMPORARY TABLE cms_library_comments');
        }

        self::assertSame(['<p>Old</p>', '<p>Reply</p>'], Capsule::table('comments')->where('subject_type', 'library')->orderBy('created_at')->pluck('text')->all());
        self::assertSame(2, (int) Capsule::table('library_texts')->where('id', $this->articleId)->value('comm_count'));
    }

    private function url(): string
    {
        return '/library/article/' . $this->articleId . '/comments';
    }

    private function articleUrl(): string
    {
        return '/library/shelf/article-' . $this->articleId . '/';
    }

    private function article(bool $published = true, bool $comments = true): int
    {
        return Fixture::insert('library_texts', [
            'cat_id'      => $this->shelf ??= Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'shelf']),
            'name'        => 'An article',
            'slug'        => 'article',
            'text'        => 'Body',
            'uploader_id' => $this->uploaderId,
            'premod'      => $published ? 1 : 0,
            'comments'    => $comments ? 1 : 0,
        ]);
    }

    private function comment(int $userId): int
    {
        return Fixture::insert('comments', [
            'subject_type' => 'library',
            'subject_id'   => $this->articleId,
            'user_id'      => $userId,
            'text'         => '<p>A comment</p>',
            'author_name'  => 'Author',
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
