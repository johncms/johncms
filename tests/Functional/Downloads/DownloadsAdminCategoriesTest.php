<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The categories of the downloads are managed in the panel: a new one is a folder made in the
 * folder of its parent, a saved one keeps its folder, the upload rules are set only by whoever
 * may decide them, and a category with subcategories is not deleted.
 */
final class DownloadsAdminCategoriesTest extends FunctionalTestCase
{
    private string $directory;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $this->moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, DownloadsPermissions::MODERATE]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(glob($this->directory . '/{,*/}*', GLOB_BRACE | GLOB_ONLYDIR) ?: []) as $folder) {
            @rmdir($folder);
        }
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function testTheTreeShowsEveryCategoryUnderItsParent(): void
    {
        $parent = $this->category('Programs', 'programs', 0, $this->directory);
        $this->category('Archivers', 'archivers', $parent, $this->directory . '/programs');

        $response = $this->handleRequest('/admin/downloads/sections', cookies: $this->actingAs($this->moderator));
        $body = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Programs', $body);
        self::assertStringContainsString('Archivers', $body);
        self::assertStringContainsString('--depth: 1', $body, 'A subcategory is indented under its parent.');
        self::assertStringContainsString('href="/admin/downloads/categories/new"', $body);
    }

    public function testARowLeadsToTheFilesOfItsSectionAndTellsWhoUploads(): void
    {
        $open = $this->category('Programs', 'programs', 0, $this->directory);
        $closed = $this->category('Archivers', 'archivers', $open, $this->directory . '/programs');
        DownloadCategory::query()->whereKey($open)->update(['field' => 1, 'total' => 7]);

        $response = $this->handleRequest('/admin/downloads/sections', cookies: $this->actingAs($this->moderator));
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        $count = $page->querySelector('.admin-tree__count a[href="/admin/downloads?section=' . $open . '"]');
        self::assertNotNull($count, 'The number of the files opens them.');
        self::assertSame('7', trim($count->textContent));
        self::assertCount(1, $page->querySelectorAll('.admin-tree__badge'), 'Only the section the members upload into says so.');
        self::assertNotNull($page->querySelector('.admin-tree__text .admin-tree__badge'), 'The badge stands beside the name.');
        self::assertNotNull($page->querySelector('.admin-tree__count a[href="/admin/downloads?section=' . $closed . '"]'));
    }

    public function testANewCategoryIsAFolderInTheFolderOfItsParent(): void
    {
        $parent = $this->category('Programs', 'programs', 0, $this->directory);
        mkdir($this->directory . '/programs');

        $response = $this->postForm('/admin/downloads/categories/new', [
            'parent'      => (string) $parent,
            'folder'      => 'games',
            'title'       => 'Games',
            'description' => 'Something to play',
        ], $this->moderator);

        $category = DownloadCategory::query()->where('name', 'games')->firstOrFail();
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/admin/downloads/categories/' . $category->id . '/edit', $response->headers->get('Location'));
        self::assertSame($parent, (int) $category->refid);
        self::assertSame($this->directory . '/programs/games', $category->dir);
        self::assertDirectoryExists($this->directory . '/programs/games');
        self::assertSame('Something to play', $category->desc);
        self::assertSame('games', $category->slug);
        self::assertSame(0, (int) $category->field, 'The upload rules are not for this moderator.');
    }

    public function testAFolderWithAnythingButLatinLettersDigitsHyphensAndUnderscoresIsRefused(): void
    {
        $response = $this->postForm('/admin/downloads/categories/new', ['parent' => '0', 'folder' => 'my games', 'title' => 'Games'], $this->moderator);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), 'The form comes back with the error.');
        self::assertFalse(DownloadCategory::query()->where('rus_name', 'Games')->exists());

        $parent = $this->category('Programs', 'programs', 0, $this->directory);
        mkdir($this->directory . '/programs');
        $this->postForm('/admin/downloads/categories/new', ['parent' => (string) $parent, 'folder' => 'old_games-2', 'title' => 'Games'], $this->moderator);

        self::assertDirectoryExists($this->directory . '/programs/old_games-2', 'A hyphen and an underscore are allowed.');
        self::assertTrue(DownloadCategory::query()->where('name', 'old_games-2')->exists());
    }

    public function testTheTagsForTheSearchEnginesAreSavedClearedAndRefusedWhenTooLong(): void
    {
        $id = $this->category('Music', 'music', 0, $this->directory);
        $url = '/admin/downloads/categories/' . $id . '/edit';

        $this->postForm($url, ['title' => 'Music', 'meta_title' => 'Free music', 'meta_description' => 'Songs'], $this->moderator);
        $category = DownloadCategory::query()->findOrFail($id);
        self::assertSame(['Music', 'Free music', 'Songs'], [$category->rus_name, $category->meta_title, $category->meta_description]);

        $refused = $this->postForm($url, ['title' => 'Music', 'meta_title' => str_repeat('a', 256)], $this->moderator);
        $page = HTMLDocument::createFromString((string) $refused->getContent(), LIBXML_NOERROR);
        self::assertNotNull($page->querySelector('#meta-title.is-invalid'));
        self::assertSame('Free music', DownloadCategory::query()->whereKey($id)->value('meta_title'));

        $this->postForm($url, ['title' => 'Music', 'meta_title' => '', 'meta_description' => ''], $this->moderator);
        self::assertNull(DownloadCategory::query()->whereKey($id)->value('meta_title'));
        self::assertNull(DownloadCategory::query()->whereKey($id)->value('meta_description'));
    }

    public function testTheUploadRulesAreSetByWhoeverMayDecideThem(): void
    {
        $category = $this->category('Music', 'music', 0, $this->directory);
        $owner = FunctionalUserFactory::createWithPermissions([
            CorePermissions::ADMIN_ACCESS,
            DownloadsPermissions::MODERATE,
            DownloadsPermissions::UPLOAD_RULES_MANAGE,
        ]);

        $this->postForm('/admin/downloads/categories/' . $category . '/edit', [
            'title'           => 'Music',
            'uploads_allowed' => '1',
            'extensions'      => 'MP3,ogg',
        ], $owner);
        self::assertSame(0, (int) DownloadCategory::query()->whereKey($category)->value('field'), 'An extension nobody allows is refused.');

        $this->postForm('/admin/downloads/categories/' . $category . '/edit', [
            'title'           => 'Music',
            'uploads_allowed' => '1',
            'extensions'      => 'MP3, aac ,mp3',
        ], $owner);
        $saved = DownloadCategory::query()->findOrFail($category);
        self::assertSame(1, (int) $saved->field);
        self::assertSame('mp3, aac', $saved->text, 'Stored the way the upload reads it.');

        $this->postForm('/admin/downloads/categories/' . $category . '/edit', ['title' => 'Songs', 'uploads_allowed' => '0'], $this->moderator);
        $saved = DownloadCategory::query()->findOrFail($category);
        self::assertSame('Songs', $saved->rus_name);
        self::assertSame(1, (int) $saved->field, 'A moderator who may not set the rules keeps them as they are.');
        self::assertSame('mp3, aac', $saved->text);
    }

    public function testARenamedSectionKeepsItsAddressUnlessAnotherIsTyped(): void
    {
        $category = $this->category('Music', 'music', 0, $this->directory);
        $url = '/admin/downloads/categories/' . $category . '/edit';
        $manual = ['slug_binding_present' => '1'];

        $this->postForm($url, ['title' => 'Songs', 'slug' => 'music'] + $manual, $this->moderator);
        self::assertSame('music', DownloadCategory::query()->whereKey($category)->value('slug'), 'A rename keeps the address.');

        $this->postForm($url, ['title' => 'Songs', 'slug' => 'Best Songs'] + $manual, $this->moderator);
        self::assertSame('best-songs', DownloadCategory::query()->whereKey($category)->value('slug'), 'A typed address is written the way an address is.');

        $this->postForm($url, ['title' => 'Songs', 'slug' => 'whatever', 'slug_linked' => '1'] + $manual, $this->moderator);
        self::assertSame('songs', DownloadCategory::query()->whereKey($category)->value('slug'), 'Linked to the title, it follows the title.');

        $this->postForm($url, ['title' => 'Melodies', 'slug' => ''] + $manual, $this->moderator);
        self::assertSame('melodies', DownloadCategory::query()->whereKey($category)->value('slug'), 'Left empty, it is made from the title.');
    }

    public function testATakenOrReservedAddressIsRefusedInsteadOfNumbered(): void
    {
        $this->category('Games', 'games', 0, $this->directory);
        $category = $this->category('Music', 'music', 0, $this->directory);
        DownloadCategory::query()->where('name', 'games')->update(['slug' => 'games']);
        DownloadCategory::query()->whereKey($category)->update(['slug' => 'music']);
        $url = '/admin/downloads/categories/' . $category . '/edit';

        foreach (['games' => 'Такой адрес уже есть у другого раздела', 'top' => 'Этот адрес занят страницей загрузок'] as $slug => $message) {
            $response = $this->postForm($url, ['title' => 'Music', 'slug' => $slug, 'slug_binding_present' => '1'], $this->moderator);

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            self::assertNotNull($page->querySelector('#category-slug.is-invalid'));
            self::assertStringContainsString($message, (string) $page->querySelector('#category-slug')?->parentElement?->parentElement?->textContent);
            self::assertSame('music', DownloadCategory::query()->whereKey($category)->value('slug'));
        }
    }

    public function testCategoriesAreReorderedOnTheirLevel(): void
    {
        $upper = $this->category('Upper', 'upper', 0, $this->directory, 1);
        $lower = $this->category('Lower', 'lower', 0, $this->directory, 2);

        $response = $this->postForm('/admin/downloads/categories/' . $lower . '/order', ['direction' => 'up'], $this->moderator);

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame(1, DownloadCategory::query()->whereKey($lower)->value('sort'));
        self::assertSame(2, DownloadCategory::query()->whereKey($upper)->value('sort'));
    }

    public function testACategoryIsDeletedWithItsFilesButNotWithSubcategories(): void
    {
        mkdir($this->directory . '/parent');
        mkdir($this->directory . '/parent/child');
        $parent = $this->category('Parent', 'parent', 0, $this->directory);
        $child = $this->category('Child', 'child', $parent, $this->directory . '/parent');
        Fixture::insert('download__files', ['refid' => $child, 'type' => 2, 'name' => 'gone.zip', 'dir' => $this->directory . '/parent/child', 'rus_name' => 'Gone']);

        $dialog = $this->handleRequest('/admin/downloads/categories/' . $parent . '/delete', cookies: $this->actingAs($this->moderator));
        self::assertSame(Response::HTTP_OK, $dialog->getStatusCode());
        self::assertTrue(DownloadCategory::query()->whereKey($parent)->exists(), 'Opening the dialog deletes nothing.');

        $refused = $this->postForm('/admin/downloads/categories/' . $parent . '/delete', [], $this->moderator);
        self::assertSame(Response::HTTP_OK, $refused->getStatusCode(), 'The dialog comes back with why.');
        self::assertTrue(DownloadCategory::query()->whereKey($parent)->exists());

        $response = $this->postForm('/admin/downloads/categories/' . $child . '/delete', [], $this->moderator);
        self::assertSame('/admin/downloads/sections', $response->headers->get('Location'));
        self::assertFalse(DownloadCategory::query()->whereKey($child)->exists());
        self::assertFalse(DownloadFile::query()->where('refid', $child)->exists(), 'Its files go with it.');
        self::assertDirectoryDoesNotExist($this->directory . '/parent/child');
    }

    public function testTheDialogCountsTheFilesWaitingForAModerator(): void
    {
        $category = $this->category('Documents', 'docs', 0, $this->directory);
        // type 3 waits for a moderator; it is deleted with the category all the same.
        Fixture::insert('download__files', ['refid' => $category, 'type' => 3, 'name' => 'a.zip', 'dir' => $this->directory . '/docs', 'rus_name' => 'Pending']);

        $dialog = (string) $this->handleRequest('/admin/downloads/categories/' . $category . '/delete', cookies: $this->actingAs($this->moderator))->getContent();

        self::assertMatchesRegularExpression('/\b1\b[^<]*файл/u', $dialog);
    }

    public function testTheCatalogLeadsToThePanelInsteadOfItsOwnForms(): void
    {
        $this->category('Programs', 'programs', 0, $this->directory);

        $body = (string) $this->handleRequest('/downloads/', cookies: $this->actingAs($this->moderator))->getContent();

        self::assertStringContainsString('href="/admin/downloads"', $body);
        self::assertStringNotContainsString('/downloads/categories/', $body);
        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest('/downloads/categories/create', cookies: $this->actingAs($this->moderator))->getStatusCode());
    }

    private function category(string $title, string $folder, int $parent, string $baseDirectory, ?int $sort = null): int
    {
        return Fixture::insert('download__category', [
            'refid'    => $parent,
            'name'     => $folder,
            'slug'     => $folder,
            'dir'      => $baseDirectory . '/' . $folder,
            'rus_name' => $title,
            'sort'     => $sort ?? 0,
        ]);
    }
}
