<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverSize;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverStorage;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The form of an article in the panel: everything about it is set there, and saving leads back to
 * the list it was opened from.
 */
final class LibraryAdminArticleFormTest extends FunctionalTestCase
{
    private const string LIST = '/admin/library?status=awaiting';

    public function testAModeratorWritesAndPublishesAtOnce(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);

        $form = (string) $this->handleRequest('/admin/library/articles/new?section=' . $section, cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('<option value="' . $section . '" selected>', $form);

        $sent = $this->postForm('/admin/library/articles/new', $this->fields($section, ['name' => 'A new one', 'tags' => 'one, two']), $moderator);

        $article = Capsule::table('library_texts')->where('name', 'A new one')->first();
        self::assertNotNull($article);
        self::assertSame('/admin/library?section=' . $section, $sent->headers->get('Location'));
        self::assertSame(1, (int) $article->premod);
        self::assertSame('a-new-one', $article->slug);
        self::assertSame($moderator->id, (int) $article->uploader_id);
        self::assertSame(2, Capsule::table('library_tags')->where('lib_text_id', $article->id)->count());
    }

    public function testEverythingAboutAnArticleIsChangedAndTheListIsOpenedAsItWas(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $other = Fixture::insert('library_cats', ['name' => 'Other']);
        $article = $this->article(['premod' => 0, 'count_views' => 3]);
        $url = '/admin/library/articles/' . $article . '/edit';

        $form = (string) $this->handleRequest($url . '?' . http_build_query(['back' => self::LIST]), cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('name="back" value="' . self::LIST . '"', $form);

        $sent = $this->postForm($url, $this->fields($other, ['name' => 'Renamed', 'slug' => 'My address', 'views' => '40', 'back' => self::LIST]), $moderator);

        self::assertSame(self::LIST, $sent->headers->get('Location'));
        $row = Capsule::table('library_texts')->where('id', $article)->first();
        self::assertSame(['Renamed', 'my-address', $other, 1, 0, 40], [$row->name, $row->slug, (int) $row->cat_id, (int) $row->premod, (int) $row->comments, (int) $row->count_views]);
    }

    public function testTheTagsForTheSearchEnginesAreSavedClearedAndRefusedWhenTooLong(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        $this->postForm('/admin/library/articles/new', $this->fields($section, ['meta_title' => ' Read "it" ', 'meta_description' => "One\r\ntwo"]), $moderator);
        $article = (int) Capsule::table('library_texts')->max('id');
        $url = '/admin/library/articles/' . $article . '/edit';
        $tags = static function () use ($article): array {
            $row = Capsule::table('library_texts')->where('id', $article)->first();

            return [$row->name, $row->meta_title, $row->meta_description];
        };
        self::assertSame(['An article', 'Read "it"', 'One two'], $tags());
        self::assertStringContainsString('name="meta_title" value="Read &quot;it&quot;"', (string) $this->handleRequest($url, cookies: $this->actingAs($moderator))->getContent());

        $refused = (string) $this->postForm($url, $this->fields($section, ['meta_title' => str_repeat('a', 256)]), $moderator)->getContent();
        self::assertStringContainsString('is-invalid" id="meta-title"', $refused);
        self::assertSame(['An article', 'Read "it"', 'One two'], $tags());

        $this->postForm($url, $this->fields($section, ['meta_title' => '', 'meta_description' => '']), $moderator);
        self::assertSame(['An article', null, null], $tags());
    }

    public function testTheSwitchHidesAnArticleAndLeavesAWaitingOneInTheQueue(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Other']);
        $off = array_diff_key($this->fields($section, []), ['published' => '']);
        $state = static function (int $article): array {
            $row = Capsule::table('library_texts')->where('id', $article)->first();

            return [(int) $row->premod, (int) $row->active];
        };

        $insert = static fn (array $state): int => Fixture::insert('library_texts', $state + ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);

        $published = $insert([]);
        $waiting = $insert(['premod' => 0]);
        $hidden = $insert(['active' => 0]);
        foreach ([$published, $waiting, $hidden] as $article) {
            $this->postForm('/admin/library/articles/' . $article . '/edit', $off, $moderator);
        }
        $this->postForm('/admin/library/articles/new', $off, $moderator);
        $new = (int) Capsule::table('library_texts')->max('id');

        self::assertSame([1, 0], $state($published), 'Hidden, not sent to the queue.');
        self::assertSame([0, 1], $state($waiting), 'Editing decides nothing.');
        self::assertSame([1, 0], $state($hidden));
        self::assertSame([1, 0], $state($new));

        $this->postForm('/admin/library/articles/' . $hidden . '/edit', $this->fields($section, []), $moderator);
        self::assertSame([1, 1], $state($hidden));
    }

    public function testAnArticleGoesOnlyIntoASectionOfArticles(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'dir' => 1]);
        $article = $this->article([]);
        $before = Capsule::table('library_texts')->where('id', $article)->first();

        $page = (string) $this->postForm('/admin/library/articles/' . $article . '/edit', $this->fields($folder, ['name' => 'Kept title']), FunctionalUserFactory::createSupervisor())->getContent();

        self::assertStringContainsString('is-invalid" id="article-section"', $page);
        self::assertStringContainsString('value="Kept title"', $page);
        self::assertEquals($before, Capsule::table('library_texts')->where('id', $article)->first());
    }

    public function testACoverThatFailsToUploadLeavesTheFormOpen(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $article = $this->article([]);
        $url = '/admin/library/articles/' . $article . '/edit';
        $broken = (string) tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($broken, 'not a picture');

        try {
            $sent = $this->handleRequest(
                $url,
                'POST',
                $this->withCsrfToken($this->fields((int) Capsule::table('library_texts')->value('cat_id'), ['name' => 'Saved all the same'])),
                cookies: $this->actingAs($moderator),
                files: ['image' => new UploadedFile($broken, 'cover.png', 'image/png', null, true)],
            );
        } finally {
            @unlink($broken);
        }

        self::assertSame($url, $sent->headers->get('Location'));
        self::assertStringContainsString('alert-danger', (string) $this->handleRequest($url, cookies: $this->actingAs($moderator))->getContent());
        self::assertSame('Saved all the same', Capsule::table('library_texts')->where('id', $article)->value('name'));
    }

    public function testTheCoverIsTakenFromAFile(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        // The covers are kept in the upload directory of the site: a number far from its own articles.
        Fixture::insert('library_texts', ['id' => 900000000, 'name' => 'Far away', 'text' => 'Body']);
        $picture = (string) tempnam(sys_get_temp_dir(), 'cover');
        imagepng(imagecreatetruecolor(300, 150), $picture);
        $covers = di(LibraryCoverStorage::class);
        $id = 0;

        try {
            $this->handleRequest(
                '/admin/library/articles/new',
                'POST',
                $this->withCsrfToken($this->fields($section, ['name' => 'With a cover'])),
                cookies: $this->actingAs($moderator),
                files: ['image' => new UploadedFile($picture, 'cover.png', 'image/png', null, true)],
            );

            $article = Capsule::table('library_texts')->where('name', 'With a cover')->first();
            self::assertNotNull($article);
            $id = (int) $article->id;
            self::assertSame([240, 120], array_slice((array) getimagesizefromstring($covers->read($id, LibraryCoverSize::Big)), 0, 2));
            self::assertTrue($covers->exists($id, LibraryCoverSize::Original));
            self::assertTrue($covers->exists($id, LibraryCoverSize::Small));
        } finally {
            if ($id > 0) {
                $covers->delete($id);
            }
            @unlink($picture);
        }
    }

    public function testOnlyAModeratorOpensTheForm(): void
    {
        $url = '/admin/library/articles/' . $this->article([]) . '/edit';
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest($url, cookies: $this->actingAs($staff))->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest('/admin/library/articles/new', cookies: $this->actingAs($staff))->getStatusCode());
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function fields(int $section, array $fields): array
    {
        return $fields + ['name' => 'An article', 'text' => '<p>Body</p>', 'section' => $section, 'published' => '1'];
    }

    /** @param array<string, mixed> $fields */
    private function article(array $fields): int
    {
        return Fixture::insert('library_texts', $fields + [
            'cat_id'   => Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']),
            'name'     => 'An article',
            'slug'     => 'an-article',
            'text'     => 'Body',
            'premod'   => 1,
            'comments' => 1,
        ]);
    }
}
