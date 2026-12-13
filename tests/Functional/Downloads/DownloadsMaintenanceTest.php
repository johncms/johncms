<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The maintenance of the downloads — the scan, the removal of missing files and the recount in the
 * panel, moving files on the site — is started by a form; opening an address changes nothing.
 */
final class DownloadsMaintenanceTest extends FunctionalTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents($this->directory . '/present.zip', 'a download');
    }

    protected function tearDown(): void
    {
        unlink($this->directory . '/present.zip');
        rmdir($this->directory);

        parent::tearDown();
    }

    public function testMissingFilesAreRemovedOnlyAfterOpeningTheDialogAndPosting(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        // type 2 is a file of the catalogue.
        $present = Fixture::insert('download__files', ['type' => 2, 'name' => 'present.zip', 'dir' => $this->directory, 'rus_name' => 'Present']);
        $missing = Fixture::insert('download__files', ['type' => 2, 'name' => 'missing.zip', 'dir' => $this->directory, 'rus_name' => 'Missing']);

        $this->handleRequest('/admin/downloads/maintenance/clean', cookies: $this->actingAs($moderator));
        self::assertTrue(DownloadFile::query()->whereKey($missing)->exists(), 'Opening the dialog removes nothing.');

        $cleaned = $this->postForm('/admin/downloads/maintenance/clean', ['section' => '0'], $moderator);
        self::assertSame(302, $cleaned->getStatusCode());
        self::assertFalse(DownloadFile::query()->whereKey($missing)->exists());
        self::assertTrue(DownloadFile::query()->whereKey($present)->exists());
    }

    public function testCountersAreRecountedOnlyByAForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $category = Fixture::insert('download__category', ['name' => 'category', 'dir' => $this->directory, 'rus_name' => 'Category', 'total' => 0]);
        Fixture::insert('download__files', ['type' => 2, 'refid' => $category, 'name' => 'present.zip', 'dir' => $this->directory, 'rus_name' => 'Present']);

        $this->handleRequest('/admin/downloads/maintenance?section=' . $category, cookies: $this->actingAs($moderator));
        self::assertSame(0, DownloadCategory::query()->whereKey($category)->value('total'), 'Opening the maintenance page counts nothing.');

        $recounted = $this->postForm('/admin/downloads/maintenance/recount', ['section' => (string) $category], $moderator);
        self::assertSame(302, $recounted->getStatusCode());
        self::assertSame(1, DownloadCategory::query()->whereKey($category)->value('total'));
    }

    public function testTheScanStartsOnlyFromAForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();

        $page = HTMLDocument::createFromString(
            (string) $this->handleRequest('/admin/downloads/maintenance', cookies: $this->actingAs($moderator))->getContent(),
            LIBXML_NOERROR,
        );

        self::assertNull($page->querySelector('.alert-info'), 'Opening the maintenance page does not scan.');
        self::assertNotNull($page->querySelector('form[method="post"][action="/admin/downloads/maintenance"] input[name="extras"]'));
    }

    public function testScanningASectionAddsFilesFoundOnDisk(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $category = Fixture::insert('download__category', ['name' => 'category', 'dir' => $this->directory, 'rus_name' => 'Category']);

        $response = $this->postForm('/admin/downloads/maintenance', ['section' => (string) $category, 'extras' => '0'], $moderator);

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue(DownloadFile::query()->where('name', 'present.zip')->exists());
    }

    public function testTheMaintenancePageRequiresBothPanelAndDownloadsPermissions(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, DownloadsPermissions::MODERATE]);
        $allowed = $this->handleRequest('/admin/downloads/maintenance', cookies: $this->actingAs($moderator));
        self::assertSame(200, $allowed->getStatusCode());

        $downloadsOnly = FunctionalUserFactory::createWithPermissions([DownloadsPermissions::MODERATE]);
        $denied = $this->handleRequest('/admin/downloads/maintenance', cookies: $this->actingAs($downloadsOnly));
        self::assertSame(403, $denied->getStatusCode());
    }

    public function testImportValidatesTheUrlInThePanel(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $category = Fixture::insert('download__category', ['name' => 'category', 'dir' => $this->directory, 'rus_name' => 'Category']);
        $response = $this->postForm('/admin/downloads/maintenance/' . $category . '/import', ['url' => 'file:///etc/passwd'], $moderator);

        self::assertSame(200, $response->getStatusCode(), 'The form comes back with the error.');
        self::assertStringContainsString('Неверная ссылка', (string) $response->getContent());
        self::assertStringContainsString('value="file:///etc/passwd"', (string) $response->getContent(), 'What was typed stays in the form.');
        self::assertFalse(DownloadFile::query()->where('refid', $category)->exists());
    }

    public function testAFileIsMovedOnlyByAConfirmedForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $target = $this->directory . '/target';
        mkdir($target);
        file_put_contents($this->directory . '/moved.zip', 'a download');
        $from = Fixture::insert('download__category', ['name' => 'from', 'dir' => $this->directory, 'rus_name' => 'From', 'total' => 0]);
        $to = Fixture::insert('download__category', ['name' => 'target', 'dir' => $target, 'rus_name' => 'Target', 'total' => 0]);
        $file = Fixture::insert('download__files', ['type' => 2, 'refid' => $from, 'name' => 'moved.zip', 'dir' => $this->directory, 'rus_name' => 'Moved']);

        try {
            $this->handleRequest('/downloads/move-file/' . $file . '/?catId=' . $to . '&do=transfer&yes', cookies: $this->actingAs($moderator));
            self::assertSame($from, DownloadFile::query()->whereKey($file)->value('refid'), 'Opening the old address moves nothing.');

            $unconfirmed = $this->postForm('/downloads/move-file/' . $file, ['catId' => (string) $to], $moderator);
            self::assertSame(409, $unconfirmed->getStatusCode());
            self::assertSame($from, DownloadFile::query()->whereKey($file)->value('refid'));

            $moved = $this->postForm('/downloads/move-file/' . $file, ['catId' => (string) $to, 'confirmed' => '1'], $moderator);
            self::assertSame(200, $moved->getStatusCode());
            self::assertSame($to, DownloadFile::query()->whereKey($file)->value('refid'));
            self::assertFileExists($target . '/moved.zip');
            self::assertSame(1, DownloadCategory::query()->whereKey($to)->value('total'), 'The counters follow the move.');
        } finally {
            @unlink($target . '/moved.zip');
            @unlink($this->directory . '/moved.zip');
            rmdir($target);
        }
    }

}
