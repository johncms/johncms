<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadFilePathService;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The files of the downloads in the panel: the list, the page of a file with its screenshots and
 * additional files, the move and the deletion. The public pages only lead there.
 */
final class DownloadsAdminFilesTest extends FunctionalTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents($this->directory . '/file.zip', 'a download');
        // The screenshots lie in a folder named after the file, shared by the workers.
        Fixture::startIdsAtRandom('download__files');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);

        parent::tearDown();
    }

    public function testTheListIsSearchedAndNarrowedToASectionWithItsSubsections(): void
    {
        $music = Fixture::insert('download__category', ['refid' => 0, 'name' => 'music', 'dir' => $this->directory . '/music', 'rus_name' => 'Music']);
        $rock = Fixture::insert('download__category', ['refid' => $music, 'name' => 'rock', 'dir' => $this->directory . '/music/rock', 'rus_name' => 'Rock']);
        Fixture::insert('download__category', ['refid' => 0, 'name' => 'music2', 'dir' => $this->directory . '/music2', 'rus_name' => 'Music 2']);
        Fixture::insert('download__files', ['type' => 2, 'refid' => $music, 'name' => 'a.mp3', 'dir' => $this->directory . '/music', 'rus_name' => 'Song in music']);
        Fixture::insert('download__files', ['type' => 3, 'refid' => $rock, 'name' => 'b.mp3', 'dir' => $this->directory . '/music/rock', 'rus_name' => 'Song in rock']);
        Fixture::insert('download__files', ['type' => 2, 'name' => 'c.mp3', 'dir' => $this->directory . '/music2', 'rus_name' => 'Song next door']);
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        $section = (string) $this->handleRequest('/admin/downloads?section=' . $music, cookies: $cookies)->getContent();
        self::assertStringContainsString('Song in music', $section);
        self::assertStringContainsString('Song in rock', $section, 'A subsection belongs to its section.');
        self::assertStringNotContainsString('Song next door', $section, 'A folder whose name begins the same is another section.');

        $awaiting = (string) $this->handleRequest('/admin/downloads?status=awaiting&q=Song', cookies: $cookies)->getContent();
        self::assertStringContainsString('Song in rock', $awaiting);
        self::assertStringNotContainsString('Song in music', $awaiting);

        $fragment = $this->handleRequest('/admin/downloads?q=next+door', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], cookies: $cookies);
        self::assertStringContainsString('data-live-list-region="results"', (string) $fragment->getContent());
        self::assertStringContainsString('Song next door', (string) $fragment->getContent());
        self::assertStringNotContainsString('<html', (string) $fragment->getContent(), 'The script gets the regions alone.');
    }

    public function testAFileWaitingForAModeratorIsAcceptedFromTheListAndTheListStaysAsItWas(): void
    {
        $music = Fixture::insert('download__category', ['refid' => 0, 'name' => 'music', 'dir' => $this->directory . '/music', 'rus_name' => 'Music']);
        $rock = Fixture::insert('download__category', ['refid' => $music, 'name' => 'rock', 'dir' => $this->directory . '/music/rock', 'rus_name' => 'Rock']);
        $id = Fixture::insert('download__files', ['type' => 3, 'refid' => $rock, 'name' => 'b.mp3', 'dir' => $this->directory . '/music/rock', 'rus_name' => 'Song in rock']);
        $supervisor = FunctionalUserFactory::createSupervisor();
        $list = '/admin/downloads?section=' . $music . '&status=awaiting';

        $page = HTMLDocument::createFromString((string) $this->handleRequest($list, cookies: $this->actingAs($supervisor))->getContent(), LIBXML_NOERROR);
        $accept = $page->querySelector('form[action="/admin/downloads/files/' . $id . '/accept"]');
        self::assertNotNull($accept, 'The row offers to accept the file at once.');
        self::assertSame($list, $accept->querySelector('input[name="back"]')?->getAttribute('value'));
        $section = $page->querySelector('a.admin-downloads-files__section');
        self::assertSame('Music / Rock', trim((string) $section?->textContent), 'The section by its whole path.');
        self::assertSame('/admin/downloads?section=' . $rock, $section?->getAttribute('href'));
        self::assertStringEndsWith(': 1', trim((string) $page->querySelector('.admin-list-footer__total')?->textContent));

        $response = $this->postForm('/admin/downloads/files/' . $id . '/accept', ['back' => $list], $supervisor);
        self::assertSame($list, $response->headers->get('Location'));
        self::assertSame(2, DownloadFile::query()->whereKey($id)->value('type'));

        $elsewhere = $this->postForm('/admin/downloads/files/' . $id . '/accept', ['back' => 'https://example.com/'], $supervisor);
        self::assertSame('/admin/downloads?status=awaiting', $elsewhere->headers->get('Location'), 'Nothing but the list is led back to.');
    }

    public function testTheListIsOrderedByAColumnAndTheOrderOutlivesTheFilters(): void
    {
        Fixture::insert('download__files', ['type' => 2, 'name' => 'a.zip', 'dir' => $this->directory, 'rus_name' => 'Beta', 'field' => 5, 'time' => 300]);
        Fixture::insert('download__files', ['type' => 2, 'name' => 'b.zip', 'dir' => $this->directory, 'rus_name' => 'Alpha', 'field' => 50, 'time' => 100]);
        Fixture::insert('download__files', ['type' => 3, 'name' => 'c.zip', 'dir' => $this->directory, 'rus_name' => 'Gamma', 'field' => 0, 'time' => 200]);
        $supervisor = FunctionalUserFactory::createSupervisor();

        self::assertSame(['Beta', 'Gamma', 'Alpha'], $this->titles('/admin/downloads', $supervisor), 'The newest first.');
        self::assertSame(['Alpha', 'Beta', 'Gamma'], $this->titles('/admin/downloads?sort=title', $supervisor), 'Titles from A.');
        self::assertSame(['Alpha', 'Beta', 'Gamma'], $this->titles('/admin/downloads?sort=downloads', $supervisor), 'The most downloaded first.');
        self::assertSame(['Gamma', 'Beta', 'Alpha'], $this->titles('/admin/downloads?sort=downloads&dir=asc', $supervisor));
        self::assertSame(['Beta', 'Gamma', 'Alpha'], $this->titles('/admin/downloads?sort=nonsense&dir=sideways', $supervisor), 'An unknown order is the usual one.');

        $page = $this->document('/admin/downloads?status=awaiting&sort=title', $supervisor);
        self::assertSame('ascending', $page->querySelector('th[aria-sort] a[href*="sort=title"]')?->parentElement?->getAttribute('aria-sort'));
        self::assertSame('/admin/downloads?status=awaiting&sort=title&dir=desc', $page->querySelector('th[aria-sort="ascending"] a')?->getAttribute('href'), 'Clicked again, the column turns the order over.');
        self::assertSame('/admin/downloads?sort=title&dir=asc', $page->querySelector('a.admin-chips__clear')?->getAttribute('href'), 'Resetting the filters keeps the order.');
    }

    public function testTheAuthorOfAFileLeadsToWhatTheyUploaded(): void
    {
        $author = FunctionalUserFactory::create(['name' => 'Uploader']);
        Fixture::insert('download__files', ['type' => 2, 'user_id' => $author->id, 'name' => 'a.zip', 'dir' => $this->directory, 'rus_name' => 'Theirs']);
        Fixture::insert('download__files', ['type' => 2, 'user_id' => 0, 'name' => 'b.zip', 'dir' => $this->directory, 'rus_name' => 'From the disk']);
        $supervisor = FunctionalUserFactory::createSupervisor();

        $page = $this->document('/admin/downloads', $supervisor);
        $link = $page->querySelector('a.admin-downloads-files__author');
        self::assertSame('Uploader', trim((string) $link?->textContent));
        self::assertSame('/admin/downloads?author=' . $author->id, $link?->getAttribute('href'));
        self::assertCount(1, $page->querySelectorAll('a.admin-downloads-files__author'), 'A file with no author names none.');

        $theirs = $this->document('/admin/downloads?author=' . $author->id, $supervisor);
        self::assertSame(['Theirs'], $this->titles('/admin/downloads?author=' . $author->id, $supervisor));
        self::assertStringContainsString('Uploader', (string) $theirs->querySelector('.admin-chips')?->textContent, 'The chip names the author.');
    }

    public function testARowShowsThePictureOfAFileOrTheIconOfItsType(): void
    {
        $picture = Fixture::insert('download__files', ['type' => 2, 'name' => 'photo.jpg', 'dir' => $this->directory, 'rus_name' => 'Photo']);
        Fixture::insert('download__files', ['type' => 2, 'name' => 'song.mp3', 'dir' => $this->directory, 'rus_name' => 'Song']);

        $page = $this->document('/admin/downloads', FunctionalUserFactory::createSupervisor());

        self::assertNotNull($page->querySelector('.admin-downloads-files__thumb img[src^="/downloads/preview/' . $picture . '?v="]'), 'The time of the file keeps a new version out of the cache.');
        self::assertNotNull($page->querySelector('.admin-downloads-files__thumb use[href$="#file-music"]'));
    }

    public function testTheFilesAreForTheModeratorsOfTheDownloads(): void
    {
        $member = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);
        $id = $this->file();

        self::assertSame(403, $this->handleRequest('/admin/downloads', cookies: $this->actingAs($member))->getStatusCode());
        self::assertSame(403, $this->postForm('/admin/downloads/files/' . $id . '/delete', [], $member)->getStatusCode());
        self::assertTrue(DownloadFile::query()->whereKey($id)->exists());
    }

    public function testThePublicPageLeadsToThePanelInsteadOfManagingTheFileItself(): void
    {
        $id = $this->file();
        $url = $this->container()->get(DownloadFilePathService::class)->getFileUrl(DownloadFile::query()->findOrFail($id));
        $supervisor = (string) $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();
        self::assertStringContainsString('href="/admin/downloads/files/' . $id . '"', $supervisor);

        $visitor = (string) $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::create()))->getContent();
        self::assertStringNotContainsString('/admin/downloads/files/', $visitor);

        self::assertSame(404, $this->postForm('/downloads/edit-file/' . $id, ['text' => 'x', 'name_link' => 'x'], FunctionalUserFactory::createSupervisor())->getStatusCode());
    }

    public function testTheFileIsSavedAndARefusedFormKeepsWhatWasTyped(): void
    {
        $id = $this->file();
        $moderator = FunctionalUserFactory::createSupervisor();

        $refused = $this->postForm('/admin/downloads/files/' . $id, ['title' => '', 'link_text' => 'Get it', 'description' => 'Typed text'], $moderator);
        self::assertSame(200, $refused->getStatusCode());
        self::assertStringContainsString('Typed text', (string) $refused->getContent());
        self::assertSame('A file', DownloadFile::query()->whereKey($id)->value('rus_name'));

        $saved = $this->postForm('/admin/downloads/files/' . $id, ['title' => 'Renamed', 'link_text' => 'Get it', 'description' => '<p>About</p>'], $moderator);
        self::assertSame(302, $saved->getStatusCode());
        $file = DownloadFile::query()->findOrFail($id);
        self::assertSame('Renamed', $file->rus_name);
        self::assertSame('Get it', $file->text);
        self::assertSame('<p>About</p>', $file->about, 'The description is kept as it was written; it is escaped when shown.');
    }

    public function testTheTagsForTheSearchEnginesAreSavedClearedAndRefusedWhenTooLong(): void
    {
        $id = $this->file();
        $url = '/admin/downloads/files/' . $id;
        $moderator = FunctionalUserFactory::createSupervisor();
        $form = ['title' => 'A file', 'link_text' => '', 'description' => ''];

        $this->postForm($url, $form + ['meta_title' => ' Get "it" ', 'meta_description' => "One\r\ntwo"], $moderator);
        $file = DownloadFile::query()->findOrFail($id);
        self::assertSame('Get "it"', $file->meta_title);
        self::assertSame('One two', $file->meta_description, 'A tag is one line.');
        self::assertSame('A file', $file->rus_name);
        self::assertSame('Get "it"', $this->document($url, $moderator)->querySelector('#meta-title')?->getAttribute('value'));

        $refused = $this->postForm($url, $form + ['meta_title' => str_repeat('я', 256), 'meta_description' => ''], $moderator);
        self::assertSame(200, $refused->getStatusCode());
        self::assertStringContainsString(str_repeat('я', 256), (string) $refused->getContent(), 'What was typed is kept.');
        self::assertSame('Get "it"', DownloadFile::query()->whereKey($id)->value('meta_title'));

        $this->postForm($url, $form + ['meta_title' => ' ', 'meta_description' => ''], $moderator);
        $file = DownloadFile::query()->findOrFail($id);
        self::assertNull($file->meta_title);
        self::assertNull($file->meta_description);
    }

    public function testTheDownloadButtonSaysTheTextOfTheLinkOrDownload(): void
    {
        $id = $this->file();
        file_put_contents($this->directory . '/file.zip', 'a file');
        $paths = $this->container()->get(DownloadFilePathService::class);
        $label = function () use ($id, $paths): string {
            $url = $paths->getFileUrl(DownloadFile::query()->findOrFail($id));
            $page = HTMLDocument::createFromString((string) $this->handleRequest($url)->getContent(), LIBXML_NOERROR);

            return trim((string) $page->querySelector('.site-dlf__download-label')?->textContent);
        };

        DownloadFile::query()->whereKey($id)->update(['text' => 'WinAMP v1.10.233']);
        self::assertSame('WinAMP v1.10.233', $label());

        DownloadFile::query()->whereKey($id)->update(['text' => '']);
        self::assertSame('Скачать', $label(), 'An empty text is the word Download.');
    }

    public function testTheTextOfTheLinkMayBeLeftEmpty(): void
    {
        $id = $this->file();
        DownloadFile::query()->whereKey($id)->update(['text' => 'Old text']);

        $response = $this->postForm('/admin/downloads/files/' . $id, ['title' => 'A file', 'link_text' => '', 'description' => ''], FunctionalUserFactory::createSupervisor());

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('', DownloadFile::query()->whereKey($id)->value('text'));
    }

    public function testARenamedFileKeepsItsAddressUnlessAnotherIsTyped(): void
    {
        $id = $this->file();
        $category = (int) DownloadFile::query()->whereKey($id)->value('refid');
        DownloadFile::query()->whereKey($id)->update(['slug' => 'a-file']);
        Fixture::insert('download__files', ['type' => 2, 'refid' => $category, 'name' => 'other.zip', 'dir' => $this->directory, 'rus_name' => 'Other', 'slug' => 'other']);
        $moderator = FunctionalUserFactory::createSupervisor();
        $url = '/admin/downloads/files/' . $id;

        $this->postForm($url, ['title' => 'Renamed', 'slug' => 'a-file'], $moderator);
        self::assertSame('a-file', DownloadFile::query()->whereKey($id)->value('slug'), 'A rename keeps the address.');

        $this->postForm($url, ['title' => 'Renamed', 'slug' => 'WinAMP 1.10'], $moderator);
        self::assertSame('winamp-110', DownloadFile::query()->whereKey($id)->value('slug'));

        $refused = $this->postForm($url, ['title' => 'Renamed', 'slug' => 'other'], $moderator);
        self::assertSame(200, $refused->getStatusCode());
        self::assertStringContainsString('Такой адрес уже есть у другого файла этого раздела.', (string) $refused->getContent());
        self::assertSame('winamp-110', DownloadFile::query()->whereKey($id)->value('slug'));

        $this->postForm($url, ['title' => 'Renamed', 'slug' => 'x', 'slug_linked' => '1'], $moderator);
        self::assertSame('renamed', DownloadFile::query()->whereKey($id)->value('slug'), 'Linked to the title, it follows the title.');
    }

    public function testTheFormsMakeAnAddressOfATitle(): void
    {
        $response = $this->postForm('/admin/downloads/slug', ['name' => 'Белка и стрелка'], FunctionalUserFactory::createSupervisor());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['slug' => 'belka-i-strelka'], json_decode((string) $response->getContent(), true));
    }

    public function testAFileIsDeletedOnlyByTheFormOfTheDialog(): void
    {
        $id = $this->file();
        $moderator = FunctionalUserFactory::createSupervisor();

        $dialog = $this->handleRequest('/admin/downloads/files/' . $id . '/delete', cookies: $this->actingAs($moderator));
        self::assertSame(200, $dialog->getStatusCode());
        self::assertStringContainsString('A file', (string) $dialog->getContent());
        self::assertTrue(DownloadFile::query()->whereKey($id)->exists(), 'Opening the dialog deletes nothing.');

        self::assertSame(302, $this->postForm('/admin/downloads/files/' . $id . '/delete', [], $moderator)->getStatusCode());
        self::assertFalse(DownloadFile::query()->whereKey($id)->exists());
        self::assertFileDoesNotExist($this->directory . '/file.zip');
    }

    public function testAnAdditionalFileIsAttachedRenamedAndDeletedOnlyThroughItsOwnFile(): void
    {
        $id = $this->file();
        $other = $this->file('Another file');
        $moderator = FunctionalUserFactory::createSupervisor();
        $upload = $this->directory . '/upload.tmp';
        file_put_contents($upload, 'an attachment');

        $this->handleRequest(
            '/admin/downloads/files/' . $id . '/attachments',
            'POST',
            $this->withCsrfToken(['title' => 'Attachment']),
            cookies: $this->actingAs($moderator),
            files: ['attachment' => new UploadedFile($upload, 'extra.zip', 'application/zip', UPLOAD_ERR_OK, true)],
        );
        $more = DownloadMoreFile::query()->where('refid', $id)->firstOrFail();
        self::assertSame('Attachment', $more->rus_name);
        self::assertFileExists($this->directory . '/' . $more->name);

        $this->postForm('/admin/downloads/files/' . $id . '/attachments/' . $more->id . '/rename', ['title' => 'Renamed'], $moderator);
        self::assertSame('Renamed', $more->refresh()->rus_name);

        $foreign = $this->postForm('/admin/downloads/files/' . $other . '/attachments/' . $more->id . '/delete', [], $moderator);
        self::assertSame(404, $foreign->getStatusCode(), 'An attachment of another file is not reached.');
        self::assertTrue(DownloadMoreFile::query()->whereKey($more->id)->exists());

        $this->postForm('/admin/downloads/files/' . $id . '/attachments/' . $more->id . '/delete', [], $moderator);
        self::assertFalse(DownloadMoreFile::query()->whereKey($more->id)->exists());
        self::assertFileDoesNotExist($this->directory . '/' . $more->name);
    }

    public function testAnAdditionalFileOfAForbiddenTypeIsRefused(): void
    {
        $id = $this->file();
        $upload = $this->directory . '/upload.tmp';
        file_put_contents($upload, '<?php echo 1;');

        $response = $this->handleRequest(
            '/admin/downloads/files/' . $id . '/attachments',
            'POST',
            $this->withCsrfToken(['title' => 'Script']),
            cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()),
            files: ['attachment' => new UploadedFile($upload, 'shell.php', 'text/plain', UPLOAD_ERR_OK, true)],
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertFalse(DownloadMoreFile::query()->where('refid', $id)->exists());
        self::assertFileExists($upload, 'The upload is left where it was.');
    }

    public function testAScreenshotIsDeletedOnlyInTheFolderOfItsFile(): void
    {
        $id = $this->file();
        $moderator = FunctionalUserFactory::createSupervisor();
        $screens = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $id;
        mkdir($screens, 0777, true);
        file_put_contents($screens . '/shot.png', 'a picture');

        try {
            $page = (string) $this->handleRequest('/admin/downloads/files/' . $id, cookies: $this->actingAs($moderator))->getContent();
            self::assertStringContainsString('/admin/downloads/files/' . $id . '/screenshots/shot.png/delete', $page);

            // A name with a slash is no screenshot at all: no route takes it.
            $this->postForm('/admin/downloads/files/' . $id . '/screenshots/..%2F..%2Ffile.zip/delete', [], $moderator);
            self::assertFileExists($this->directory . '/file.zip');
            self::assertSame(404, $this->postForm('/admin/downloads/files/' . $id . '/screenshots/missing.png/delete', [], $moderator)->getStatusCode());

            $this->postForm('/admin/downloads/files/' . $id . '/screenshots/shot.png/delete', [], $moderator);
            self::assertFileDoesNotExist($screens . '/shot.png');
            self::assertFileExists($this->directory . '/file.zip');
        } finally {
            @unlink($screens . '/shot.png');
            @rmdir($screens);
        }
    }

    public function testAFileIsMovedOnlyByWhoeverMayMoveFiles(): void
    {
        $target = $this->directory . '/target';
        mkdir($target);
        $from = Fixture::insert('download__category', ['name' => 'from', 'dir' => $this->directory, 'rus_name' => 'From', 'total' => 1]);
        $to = Fixture::insert('download__category', ['name' => 'target', 'dir' => $target, 'rus_name' => 'Target', 'total' => 0]);
        $file = Fixture::insert('download__files', ['type' => 2, 'refid' => $from, 'name' => 'file.zip', 'dir' => $this->directory, 'rus_name' => 'Moved']);

        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, DownloadsPermissions::MODERATE]);
        self::assertSame(403, $this->postForm('/admin/downloads/files/' . $file . '/move', ['section' => (string) $to], $moderator)->getStatusCode());
        self::assertStringNotContainsString(
            '/move"',
            (string) $this->handleRequest('/admin/downloads/files/' . $file, cookies: $this->actingAs($moderator))->getContent(),
            'The page offers no move to whoever may not.'
        );
        self::assertSame($from, DownloadFile::query()->whereKey($file)->value('refid'));

        $moved = $this->postForm('/admin/downloads/files/' . $file . '/move', ['section' => (string) $to], FunctionalUserFactory::createSupervisor());
        self::assertSame(302, $moved->getStatusCode());
        self::assertSame($to, DownloadFile::query()->whereKey($file)->value('refid'));
        self::assertFileExists($target . '/file.zip');
        self::assertSame(1, DownloadCategory::query()->whereKey($to)->value('total'), 'The counters follow the move.');
    }

    public function testThePageTellsWhatIsKnownOfTheFileAndLeadsToTheList(): void
    {
        $author = FunctionalUserFactory::create();
        $id = $this->file();
        DownloadFile::query()->whereKey($id)->update(['user_id' => $author->id, 'field' => 1234, 'rate' => '5|2', 'comm_count' => 3]);
        $section = (int) DownloadFile::query()->whereKey($id)->value('refid');

        $page = $this->document('/admin/downloads/files/' . $id, FunctionalUserFactory::createSupervisor());

        $facts = [];
        foreach ($page->querySelectorAll('.admin-downloads-file .admin-facts__row') as $row) {
            $facts[trim((string) $row->querySelector('dt')?->textContent)] = trim((string) $row->querySelector('dd')?->textContent);
        }
        self::assertSame('Files', $facts['Раздел'] ?? null);
        self::assertSame((string) $author->name, $facts['Автор'] ?? null);
        self::assertSame('+5 / −2', $facts['Рейтинг'] ?? null);
        self::assertSame('3', $facts['Комментарии'] ?? null);
        self::assertNotNull($page->querySelector('.admin-downloads-file a[href="/admin/downloads?section=' . $section . '"]'));
        self::assertNotNull($page->querySelector('.admin-downloads-file a[href="/admin/downloads?author=' . $author->id . '"]'));
        self::assertNull($page->querySelector('form.admin-downloads-queue'), 'A published file has nothing to accept.');
    }

    public function testAWaitingFileIsAcceptedFromItsPageAndStaysThere(): void
    {
        $id = $this->file();
        DownloadFile::query()->whereKey($id)->update(['type' => 3]);
        $moderator = FunctionalUserFactory::createSupervisor();

        $form = $this->document('/admin/downloads/files/' . $id, $moderator)->querySelector('form.admin-downloads-queue');
        self::assertNotNull($form);
        self::assertSame('/admin/downloads/files/' . $id . '/accept', $form->getAttribute('action'));
        self::assertSame('/admin/downloads/files/' . $id, $form->querySelector('input[name="back"]')?->getAttribute('value'));

        $response = $this->postForm('/admin/downloads/files/' . $id . '/accept', ['back' => '/admin/downloads/files/' . $id], $moderator);
        self::assertSame('/admin/downloads/files/' . $id, $response->headers->get('Location'));
        self::assertSame(2, DownloadFile::query()->whereKey($id)->value('type'));
    }

    public function testAnAdditionalFileIsOnlyUploadedAndNamedByItsFileWhenItsLinkIsLeftEmpty(): void
    {
        $id = $this->file();
        $moderator = FunctionalUserFactory::createSupervisor();
        $page = $this->document('/admin/downloads/files/' . $id, $moderator);
        $form = $page->querySelector('form[action="/admin/downloads/files/' . $id . '/attachments"]');
        self::assertNotNull($form);
        self::assertNull($form->querySelector('[name="url"]'), 'Nothing is fetched by a link any more.');
        self::assertNull($form->querySelector('[name="filename"]'));
        self::assertNull($page->querySelector('[name^="audio"]'), 'The ID3 tags are not written into the file any more.');

        $upload = $this->directory . '/upload.tmp';
        file_put_contents($upload, 'an attachment');
        $this->handleRequest(
            '/admin/downloads/files/' . $id . '/attachments',
            'POST',
            $this->withCsrfToken(['title' => '', 'url' => 'https://example.com/other.zip']),
            cookies: $this->actingAs($moderator),
            files: ['attachment' => new UploadedFile($upload, 'manual.pdf', 'application/pdf', UPLOAD_ERR_OK, true)],
        );

        $more = DownloadMoreFile::query()->where('refid', $id)->firstOrFail();
        self::assertSame('manual.pdf', $more->rus_name);
        self::assertSame('file' . $id . '_manual.pdf', $more->name);
    }

    public function testScreenshotsComeWithTheFormOfThePageSeveralAtOnce(): void
    {
        $id = $this->file();
        $screens = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $id;
        $moderator = FunctionalUserFactory::createSupervisor();

        try {
            // More than two: the names given by the time alone would meet within one second.
            $response = $this->saveWithPictures($id, ['title' => 'Renamed', 'link_text' => 'Get it'], ['one', 'two', 'three', 'four'], $moderator);
            self::assertSame(302, $response->getStatusCode());
            self::assertCount(4, glob($screens . '/*.png') ?: [], 'None of them overwrites another.');
            self::assertSame('Renamed', DownloadFile::query()->whereKey($id)->value('rus_name'));

            $refused = $this->saveWithPictures($id, ['title' => '', 'link_text' => 'Get it'], ['five'], $moderator);
            self::assertSame(200, $refused->getStatusCode(), 'The form comes back with the error.');
            self::assertCount(5, glob($screens . '/*.png') ?: [], 'The browser cannot give the pictures back, so they are kept.');
            $alert = (string) HTMLDocument::createFromString((string) $refused->getContent(), LIBXML_NOERROR)->querySelector('.alert-danger')?->textContent;
            self::assertStringContainsString('1 скриншот прикреплён.', $alert, 'Told as what was done all the same.');
        } finally {
            if (is_dir($screens)) {
                $this->removeDirectory($screens);
            }
        }
    }

    public function testTheFileIsReplacedByANewVersionThatKeepsEverythingElse(): void
    {
        $id = $this->file();
        file_put_contents($this->directory . '/file.zip', 'old version');
        DownloadFile::query()->whereKey($id)->update(['field' => 42, 'comm_count' => 2]);
        $moderator = FunctionalUserFactory::createSupervisor();

        // Larger than the limit of the uploads of the members: the panel has none of its own.
        $version = str_repeat('v', 1024 * ((int) config('johncms.flsz') + 1));
        $response = $this->saveWithFile($id, 'file-v2.zip', $version, $moderator);

        self::assertSame(302, $response->getStatusCode());
        $file = DownloadFile::query()->findOrFail($id);
        self::assertSame('file-v2.zip', $file->name);
        self::assertSame($version, file_get_contents($this->directory . '/file-v2.zip'));
        self::assertFileDoesNotExist($this->directory . '/file.zip', 'The old version is deleted from the disk.');
        self::assertSame(42, (int) $file->field);
        self::assertSame(2, (int) $file->comm_count);

        // The same name is the old version, overwritten in place.
        $this->saveWithFile($id, 'file-v2.zip', 'third version', $moderator);
        self::assertSame('file-v2.zip', DownloadFile::query()->whereKey($id)->value('name'));
        self::assertSame('third version', file_get_contents($this->directory . '/file-v2.zip'));
    }

    public function testAReplacementOfAForbiddenTypeLeavesTheFileAsItWas(): void
    {
        $id = $this->file();
        file_put_contents($this->directory . '/file.zip', 'old version');

        $response = $this->saveWithFile($id, 'shell.php', '<?php echo 1;', FunctionalUserFactory::createSupervisor(), 'Renamed');

        self::assertSame(200, $response->getStatusCode(), 'The page says what was refused instead of leaving it.');
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        $alert = (string) $page->querySelector('.alert-danger')?->textContent;
        self::assertStringContainsString('php', $alert, 'Why the file was refused.');
        self::assertStringContainsString('Файл сохранён', $alert, 'And what was saved all the same.');
        self::assertNull($page->querySelector('[data-admin-toast], .toast'), 'No success is told.');
        self::assertSame('Renamed', DownloadFile::query()->whereKey($id)->value('rus_name'));
        self::assertSame('file.zip', DownloadFile::query()->whereKey($id)->value('name'));
        self::assertSame('old version', file_get_contents($this->directory . '/file.zip'));
        self::assertFileDoesNotExist($this->directory . '/shell.php');
    }

    private function saveWithFile(int $id, string $name, string $content, User $user, string $title = 'A file'): Response
    {
        $upload = $this->directory . '/upload-' . bin2hex(random_bytes(3)) . '.tmp';
        file_put_contents($upload, $content);

        return $this->handleRequest(
            '/admin/downloads/files/' . $id,
            'POST',
            $this->withCsrfToken(['title' => $title, 'link_text' => 'Get it']),
            cookies: $this->actingAs($user),
            files: ['file' => new UploadedFile($upload, $name, 'application/octet-stream', UPLOAD_ERR_OK, true)],
        );
    }

    /**
     * @param array<string, string> $fields
     * @param list<string>          $names
     */
    private function saveWithPictures(int $id, array $fields, array $names, User $user): Response
    {
        $files = [];
        foreach ($names as $name) {
            $path = $this->directory . '/' . $name . '.png';
            imagepng(imagecreatetruecolor(40, 30), $path);
            $files[] = new UploadedFile($path, $name . '.png', 'image/png', UPLOAD_ERR_OK, true);
        }

        return $this->handleRequest(
            '/admin/downloads/files/' . $id,
            'POST',
            $this->withCsrfToken($fields),
            cookies: $this->actingAs($user),
            files: ['screenshots' => $files],
        );
    }

    private function file(string $title = 'A file'): int
    {
        $category = Fixture::insert('download__category', ['name' => 'files', 'dir' => $this->directory, 'rus_name' => 'Files', 'total' => 1]);

        return Fixture::insert('download__files', ['type' => 2, 'refid' => $category, 'name' => 'file.zip', 'dir' => $this->directory, 'rus_name' => $title]);
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? $this->removeDirectory($entry) : unlink($entry);
        }
        rmdir($directory);
    }

    /** @return list<string> */
    private function titles(string $uri, User $user): array
    {
        $titles = [];
        foreach ($this->document($uri, $user)->querySelectorAll('.admin-downloads-files .admin-list-name') as $link) {
            $titles[] = trim($link->textContent);
        }

        return $titles;
    }

    private function document(string $uri, User $user): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->handleRequest($uri, cookies: $this->actingAs($user))->getContent(), LIBXML_NOERROR);
    }
}
