<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A file is added from the panel: into any section, whatever the section allows the members, and
 * published at once; the form names what it refused beside its field. The list, the tree of the
 * sections and the catalog lead to it.
 */
final class DownloadsAdminNewFileTest extends FunctionalTestCase
{
    private string $directory;

    private User $moderator;

    private int $parent;

    private int $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/programs/players', 0777, true);
        // The screenshots lie in a folder named after the file, shared by the workers.
        Fixture::startIdsAtRandom('download__files');
        $this->moderator = FunctionalUserFactory::createSupervisor();
        $this->parent = Fixture::insert('download__category', ['name' => 'programs', 'slug' => 'programs', 'dir' => $this->directory . '/programs', 'rus_name' => 'Programs', 'total' => 3]);
        // field = 0: the members may not upload here at all.
        $this->section = Fixture::insert('download__category', [
            'refid'    => $this->parent,
            'name'     => 'players',
            'slug'     => 'players',
            'dir'      => $this->directory . '/programs/players',
            'rus_name' => 'Players',
            'field'    => 0,
            'total'    => 1,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(glob($this->directory . '/{,*/,*/*/}*', GLOB_BRACE) ?: []) as $entry) {
            is_dir($entry) ? @rmdir($entry) : @unlink($entry);
        }
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function testTheFormOpensOnTheSectionItWasAskedFor(): void
    {
        $response = $this->handleRequest('/admin/downloads/files/new?section=' . $this->section, cookies: $this->actingAs($this->moderator));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        $selected = $page->querySelector('#file-section option[selected]');
        self::assertNotNull($selected);
        self::assertSame((string) $this->section, $selected->getAttribute('value'));
        self::assertSame('Programs / Players', trim($selected->textContent));
    }

    public function testAFileIsAddedPublishedWhateverTheSectionAllowsTheMembers(): void
    {
        $response = $this->add(['link_text' => 'WinAMP v1.10.233'], 'WinAMP v1.10.233.exe');

        $file = DownloadFile::query()->firstOrFail();
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/admin/downloads/files/' . $file->id, $response->headers->get('Location'));
        self::assertSame(2, $file->type, 'Published at once.');
        self::assertSame('WinAMP v1.10.233', $file->rus_name, 'The title is the name of the file without its extension.');
        self::assertSame('winamp-v110233', $file->slug);
        self::assertSame('WinAMP v1.10.233', $file->text);
        self::assertSame($this->moderator->id, (int) $file->user_id);
        self::assertSame($this->section, (int) $file->refid);
        self::assertFileExists($this->directory . '/programs/players/' . $file->name);
        self::assertSame(2, (int) DownloadCategory::query()->whereKey($this->section)->value('total'));
        self::assertSame(4, (int) DownloadCategory::query()->whereKey($this->parent)->value('total'), 'The section above counts it too.');
    }

    public function testATypedTitleAndAddressAreKeptAndAnotherFileIsOffered(): void
    {
        $response = $this->add(['title' => 'Player', 'slug' => 'My Player', 'slug_binding_present' => '1', 'more' => '1'], 'setup.exe');

        self::assertSame('/admin/downloads/files/new?section=' . $this->section, $response->headers->get('Location'), 'Save and add another opens an empty form in the same section.');
        $file = DownloadFile::query()->firstOrFail();
        self::assertSame('Player', $file->rus_name);
        self::assertSame('my-player', $file->slug);
    }

    public function testTheTagsForTheSearchEnginesComeWithANewFile(): void
    {
        $refused = $this->add(['meta_description' => str_repeat('a', 501)], 'setup.exe');
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $refused->getStatusCode());
        $page = HTMLDocument::createFromString((string) $refused->getContent(), LIBXML_NOERROR);
        self::assertNotNull($page->querySelector('#meta-description.is-invalid'));

        $this->add(['meta_title' => 'Get the player', 'meta_description' => 'It plays'], 'setup.exe');
        $file = DownloadFile::query()->firstOrFail();
        self::assertSame('Get the player', $file->meta_title);
        self::assertSame('It plays', $file->meta_description);
        self::assertSame('setup', $file->rus_name);
    }

    public function testWhatTheFormRefusesIsNamedBesideItsField(): void
    {
        Fixture::insert('download__files', ['type' => 2, 'refid' => $this->section, 'name' => 'old.exe', 'dir' => $this->directory . '/programs/players', 'rus_name' => 'Old', 'slug' => 'taken']);

        $cases = [
            'file'    => [[], null],
            'section' => [['section' => '0'], 'setup.exe'],
            'slug'    => [['slug' => 'taken', 'slug_binding_present' => '1'], 'setup.exe'],
        ];
        foreach ($cases as $field => [$fields, $name]) {
            $response = $this->add($fields, $name);

            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), $field);
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            $selector = ['file' => '#new-file ~ .invalid-feedback', 'section' => '#file-section.is-invalid', 'slug' => '#file-slug.is-invalid'][$field];
            self::assertNotNull($page->querySelector($selector), $field);
        }

        $refused = $this->add([], 'script.php');
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $refused->getStatusCode(), 'A type the downloads do not know is refused.');
        self::assertSame(1, DownloadFile::query()->count());
    }

    public function testTheScreenshotsComeWithTheFile(): void
    {
        $picture = $this->directory . '/shot.png';
        imagepng(imagecreatetruecolor(40, 30), $picture);
        $response = $this->add([], 'setup.exe', ['screenshots' => [new UploadedFile($picture, 'shot.png', 'image/png', UPLOAD_ERR_OK, true)]]);

        $file = DownloadFile::query()->firstOrFail();
        $screens = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $file->id;
        try {
            self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
            self::assertCount(1, glob($screens . '/*.png') ?: []);
        } finally {
            array_map(unlink(...), glob($screens . '/*') ?: []);
            @rmdir($screens);
        }
    }

    public function testThePanelAndTheCatalogLeadToTheForm(): void
    {
        $url = '/admin/downloads/files/new?section=' . $this->section;
        $cookies = $this->actingAs($this->moderator);

        $list = HTMLDocument::createFromString((string) $this->handleRequest('/admin/downloads?section=' . $this->section, cookies: $cookies)->getContent(), LIBXML_NOERROR);
        self::assertNotNull($list->querySelector('a[href="' . $url . '"]'), 'The list narrowed to a section adds into it.');

        $tree = HTMLDocument::createFromString((string) $this->handleRequest('/admin/downloads/sections', cookies: $cookies)->getContent(), LIBXML_NOERROR);
        self::assertNotNull($tree->querySelector('.admin-tree a[href="' . $url . '"]'), 'The menu of a section adds into it.');

        $catalog = HTMLDocument::createFromString((string) $this->handleRequest('/downloads/programs/players/', cookies: $cookies)->getContent(), LIBXML_NOERROR);
        self::assertNotNull($catalog->querySelector('a[href="' . $url . '"]'), 'Whoever the panel lets in adds a file there.');
        self::assertNull($catalog->querySelector('a[href^="/downloads/upload/"]'));
    }

    /**
     * @param array<string, string>       $fields
     * @param array<string, mixed>        $extraFiles
     */
    private function add(array $fields, ?string $name, array $extraFiles = []): Response
    {
        $files = $extraFiles;
        if ($name !== null) {
            $upload = $this->directory . '/upload-' . bin2hex(random_bytes(3)) . '.tmp';
            file_put_contents($upload, str_repeat('x', 2048));
            $files['file'] = new UploadedFile($upload, $name, 'application/octet-stream', UPLOAD_ERR_OK, true);
        }

        return $this->handleRequest(
            '/admin/downloads/files/new',
            'POST',
            $this->withCsrfToken($fields + ['section' => (string) $this->section]),
            cookies: $this->actingAs($this->moderator),
            files: $files,
        );
    }
}
