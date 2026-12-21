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
    private const string LIST = '/admin/library/articles?status=awaiting';

    public function testAModeratorWritesAndPublishesAtOnce(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);

        $form = (string) $this->handleRequest('/admin/library/articles/new?section=' . $section, cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('<option value="' . $section . '" selected>', $form);

        $sent = $this->postForm('/admin/library/articles/new', $this->fields($section, ['name' => 'A new one', 'tags' => 'one, two']), $moderator);

        $article = Capsule::table('library_texts')->where('name', 'A new one')->first();
        self::assertNotNull($article);
        self::assertSame('/admin/library/articles?section=' . $section, $sent->headers->get('Location'));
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

    public function testTheTextAndTheCoverAreTakenFromFiles(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        // The covers are kept in the upload directory of the site: a number far from its own articles.
        Fixture::insert('library_texts', ['id' => 900000000, 'name' => 'Far away', 'text' => 'Body']);
        $text = (string) tempnam(sys_get_temp_dir(), 'text');
        file_put_contents($text, "First <line>\n\nSecond line");
        $picture = (string) tempnam(sys_get_temp_dir(), 'cover');
        imagepng(imagecreatetruecolor(300, 150), $picture);
        $covers = di(LibraryCoverStorage::class);
        $id = 0;

        try {
            $this->handleRequest(
                '/admin/library/articles/new',
                'POST',
                $this->withCsrfToken($this->fields($section, ['name' => 'From files', 'text' => ''])),
                cookies: $this->actingAs($moderator),
                files: [
                    'textfile' => new UploadedFile($text, 'article.txt', 'text/plain', null, true),
                    'image'    => new UploadedFile($picture, 'cover.png', 'image/png', null, true),
                ],
            );

            $article = Capsule::table('library_texts')->where('name', 'From files')->first();
            self::assertNotNull($article);
            $id = (int) $article->id;
            self::assertSame('<p>First &lt;line&gt;</p><p>Second line</p>', $article->text);
            self::assertSame([240, 120], array_slice((array) getimagesizefromstring($covers->read($id, LibraryCoverSize::Big)), 0, 2));
            self::assertTrue($covers->exists($id, LibraryCoverSize::Original));
            self::assertTrue($covers->exists($id, LibraryCoverSize::Small));
        } finally {
            if ($id > 0) {
                $covers->delete($id);
            }
            @unlink($text);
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
