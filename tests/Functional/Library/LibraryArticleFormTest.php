<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Writing an article and changing it: where a member may write, what a form sent back keeps, and
 * where the visitor lands after saving.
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
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf']);

        $page = (string) $this->postForm('/library/article/create?id=' . $section, ['name' => '', 'announce' => 'Kept announcement', 'text' => ''], $moderator)->getContent();

        self::assertStringContainsString('id="article-name-errors"', $page);
        self::assertStringContainsString('Kept announcement', $page);
        self::assertSame(0, Capsule::table('library_texts')->count());
    }

    public function testAModeratorPublishesAtOnce(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);

        $sent = $this->postForm('/library/article/create?id=' . $section, ['name' => 'Published', 'text' => '<p>Body</p>'], $moderator);

        $article = Capsule::table('library_texts')->where('name', 'Published')->first();
        self::assertSame(1, (int) $article->premod);
        self::assertStringStartsWith('/library/shelf/', (string) $sent->headers->get('Location'));
    }

    public function testTheAuthorChangesTheTextButNotTheSection(): void
    {
        $author = FunctionalUserFactory::create();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        $other = Fixture::insert('library_cats', ['name' => 'Other', 'slug' => 'other']);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Old', 'text' => '<p>Old</p>', 'premod' => 1, 'uploader_id' => $author->id]);

        $sent = $this->postForm('/library/article/' . $article . '/edit', ['name' => 'New', 'text' => '<p>New</p>', 'section_id' => $other, 'published' => '0'], $author);

        $row = Capsule::table('library_texts')->where('id', $article)->first();
        self::assertSame('New', $row->name);
        self::assertSame('<p>New</p>', $row->text);
        self::assertSame($section, (int) $row->cat_id);
        self::assertSame(1, (int) $row->premod);
        self::assertStringStartsWith('/library/shelf/', (string) $sent->headers->get('Location'));
    }

    public function testAModeratorMovesAnArticleOnlyIntoASectionOfArticles(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf']);
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'dir' => 1]);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Old', 'text' => '<p>Old</p>', 'premod' => 1]);

        $this->postForm('/library/article/' . $article . '/edit', ['name' => 'Old', 'text' => '<p>Old</p>', 'section_id' => $folder, 'published' => '1'], $moderator);

        self::assertSame($section, (int) Capsule::table('library_texts')->where('id', $article)->value('cat_id'));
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

    public function testACoverThatFailsToUploadIsReportedAfterSaving(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'Old', 'slug' => 'old', 'text' => '<p>Old</p>', 'premod' => 1]);
        $broken = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($broken, 'not a picture');

        try {
            $sent = $this->handleRequest(
                '/library/article/' . $article . '/edit',
                'POST',
                $this->withCsrfToken(['name' => 'Old', 'text' => '<p>Old</p>', 'section_id' => $section, 'published' => '1']),
                cookies: $this->actingAs($moderator),
                files: ['image' => new UploadedFile($broken, 'cover.png', 'image/png', null, true)],
            );
        } finally {
            @unlink($broken);
        }

        $page = (string) $this->handleRequest((string) $sent->headers->get('Location'), cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('data-toast="warning"', $page);
        self::assertStringNotContainsString('data-toast="success"', $page);
    }
}
