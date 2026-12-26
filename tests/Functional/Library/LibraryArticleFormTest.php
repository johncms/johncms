<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A member writes an article and changes their own: where they may write, what a form sent back
 * keeps, and where they land after saving. The moderators have a form in the panel.
 */
final class LibraryArticleFormTest extends FunctionalTestCase
{
    public function testAMemberWritesIntoAnOpenSectionForTheModerators(): void
    {
        $member = FunctionalUserFactory::create();
        $open = Fixture::insert('library_cats', ['name' => 'Open', 'slug' => 'open', 'user_add' => 1]);

        $sent = $this->postForm('/library/article/create?id=' . $open, ['name' => 'Mine', 'text' => '<p>Body</p>', 'tags' => 'one, two'], $member);

        self::assertSame('/library/open/', $sent->headers->get('Location'));
        $article = Capsule::table('library_texts')->where('name', 'Mine')->first();
        self::assertNotNull($article);
        self::assertSame(0, (int) $article->premod);
        self::assertSame(2, Capsule::table('library_tags')->where('lib_text_id', $article->id)->count());
    }

    public function testAMemberDoesNotWriteIntoASectionClosedToThem(): void
    {
        $member = FunctionalUserFactory::create();
        $closed = Fixture::insert('library_cats', ['name' => 'Closed']);

        self::assertSame(403, $this->handleRequest('/library/article/create?id=' . $closed, cookies: $this->actingAs($member))->getStatusCode());
        $this->postForm('/library/article/create?id=' . $closed, ['name' => 'Mine', 'text' => '<p>Body</p>'], $member);

        self::assertFalse(Capsule::table('library_texts')->where('name', 'Mine')->exists());
    }

    public function testAFormSentBackKeepsItsFieldsAndSaysWhatIsWrong(): void
    {
        $member = FunctionalUserFactory::create();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'user_add' => 1]);

        $page = (string) $this->postForm('/library/article/create?id=' . $section, ['name' => '', 'announce' => 'Kept announcement', 'text' => ''], $member)->getContent();

        self::assertStringContainsString('id="article-name-errors"', $page);
        self::assertStringContainsString('Kept announcement', $page);
        self::assertSame(0, Capsule::table('library_texts')->count());
    }

    public function testTheAuthorChangesTheTextButNotWhatTheModeratorsSet(): void
    {
        $author = FunctionalUserFactory::create();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        $other = Fixture::insert('library_cats', ['name' => 'Other', 'slug' => 'other']);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Old', 'slug' => 'chosen', 'text' => '<p>Old</p>', 'premod' => 1, 'count_views' => 7, 'uploader_id' => $author->id, 'meta_title' => 'Set by a moderator']);

        $sent = $this->postForm('/library/article/' . $article . '/edit', ['name' => 'New', 'text' => '<p>New</p>', 'section' => $other, 'slug' => 'mine', 'views' => '900', 'meta_title' => 'Mine'], $author);

        $row = Capsule::table('library_texts')->where('id', $article)->first();
        self::assertSame('New', $row->name);
        self::assertSame('<p>New</p>', $row->text);
        self::assertSame($section, (int) $row->cat_id);
        self::assertSame(1, (int) $row->premod);
        self::assertSame('chosen', $row->slug, 'The address stays with the article.');
        self::assertSame(7, (int) $row->count_views);
        self::assertSame('Set by a moderator', $row->meta_title);
        self::assertStringStartsWith('/library/shelf/', (string) $sent->headers->get('Location'));
    }

    public function testTheAuthorOfAnArticleWaitingForModerationGoesBackToItsSection(): void
    {
        $author = FunctionalUserFactory::create();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf', 'user_add' => 1]);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Draft', 'text' => '<p>Old</p>', 'premod' => 0, 'uploader_id' => $author->id]);

        $sent = $this->postForm('/library/article/' . $article . '/edit', ['name' => 'Draft', 'text' => '<p>New</p>'], $author);

        self::assertSame('/library/shelf/', $sent->headers->get('Location'));
        self::assertStringContainsString('data-toast="success"', (string) $this->handleRequest('/library/shelf/', cookies: $this->actingAs($author))->getContent());
    }

    public function testAHiddenArticleStaysHiddenWhenItsAuthorChangesIt(): void
    {
        $author = FunctionalUserFactory::create();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf', 'user_add' => 1]);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Old', 'text' => '<p>Old</p>', 'premod' => 1, 'active' => 0, 'uploader_id' => $author->id]);

        $sent = $this->postForm('/library/article/' . $article . '/edit', ['name' => 'New', 'text' => '<p>New</p>'], $author);

        self::assertSame('/library/shelf/', $sent->headers->get('Location'), 'The author has no page of it to open.');
        $row = Capsule::table('library_texts')->where('id', $article)->first();
        self::assertSame(['New', 1, 0], [$row->name, (int) $row->premod, (int) $row->active]);
    }

    public function testAnArticleOfAnotherIsNotChangedOnTheSite(): void
    {
        $article = Fixture::insert('library_texts', ['cat_id' => Fixture::insert('library_cats', ['name' => 'Shelf']), 'name' => 'Old', 'text' => '<p>Old</p>', 'premod' => 1, 'uploader_id' => FunctionalUserFactory::create()->id]);

        foreach ([FunctionalUserFactory::create(), FunctionalUserFactory::createSupervisor()] as $user) {
            self::assertSame(403, $this->handleRequest('/library/article/' . $article . '/edit', cookies: $this->actingAs($user))->getStatusCode());
        }
    }
}
