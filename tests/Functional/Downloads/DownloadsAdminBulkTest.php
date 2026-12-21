<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * What is done at once to the files chosen in the list of the panel: the choice is shown to be
 * confirmed, then carried out, and the list opens again as it was.
 */
final class DownloadsAdminBulkTest extends FunctionalTestCase
{
    private const string LIST = '/admin/downloads?status=awaiting&sort=title';

    private string $directory;
    private int $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $this->section = Fixture::insert('download__category', ['name' => 'files', 'dir' => $this->directory, 'rus_name' => 'Files', 'total' => 0]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/{,*/}*', GLOB_BRACE) ?: [] as $entry) {
            is_dir($entry) ? null : unlink($entry);
        }
        foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
            rmdir($folder);
        }
        rmdir($this->directory);

        parent::tearDown();
    }

    public function testTheListOffersToChooseFilesAndTheMoveOnlyToWhoeverMayMove(): void
    {
        $this->file('One', 3);

        $supervisor = $this->page('/admin/downloads', FunctionalUserFactory::createSupervisor());
        self::assertNotNull($supervisor->querySelector('form#downloads-bulk-form[action="/admin/downloads/bulk"]'));
        self::assertNotNull($supervisor->querySelector('input[name="ids[]"][form="downloads-bulk-form"]'));
        self::assertNotNull($supervisor->querySelector('[data-bulk-bar] [data-bulk-action="move"][data-bulk-target="' . $this->section . '"]'));

        $moderator = $this->page('/admin/downloads', $this->moderator());
        self::assertNotNull($moderator->querySelector('[data-bulk-bar] [data-bulk-action="publish"]'));
        self::assertNull($moderator->querySelector('[data-bulk-action="move"]'));
        self::assertNull($moderator->querySelector('#downloads-bulk-form option[value="move"]'));
    }

    public function testTheChoiceIsConfirmedBeforeAnythingChanges(): void
    {
        $first = $this->file('Alpha', 3);
        $second = $this->file('Beta', 3);

        $response = $this->handleRequest(
            '/admin/downloads/bulk',
            'POST',
            $this->withCsrfToken(['bulk_action' => 'publish', 'ids' => [(string) $second, (string) $first, 'x', '999999'], 'back' => self::LIST]),
            server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
            cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()),
        );
        $dialog = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertNull($dialog->querySelector('.admin-page'), 'The modal gets the dialog alone.');
        self::assertSame(['Alpha', 'Beta'], $this->names($dialog), 'The files that exist, by title.');
        self::assertNotNull($dialog->querySelector('input[name="confirmed"]'));
        self::assertSame(self::LIST, $dialog->querySelector('input[name="back"]')?->getAttribute('value'));
        self::assertSame(3, DownloadFile::query()->whereKey($first)->value('type'), 'Nothing is accepted yet.');
    }

    public function testHiddenFilesLeaveTheSiteAndTheQueueAndComeBack(): void
    {
        $waiting = $this->file('Waiting', 3);
        $published = $this->file('Published', 2);
        $fields = ['ids' => [(string) $waiting, (string) $published], 'confirmed' => '1'];
        $supervisor = FunctionalUserFactory::createSupervisor();
        $visible = static fn (): int => DownloadFile::query()->where(DownloadFile::PUBLISHED)->count();
        $counted = fn (): mixed => DownloadCategory::query()->whereKey($this->section)->value('total');

        $this->postForm('/admin/downloads/bulk', ['bulk_action' => 'unpublish'] + $fields, $supervisor);
        self::assertSame(2, DownloadFile::query()->where('type', 2)->where('active', 0)->count());
        self::assertSame(0, $counted());

        $this->postForm('/admin/downloads/bulk', ['bulk_action' => 'publish'] + $fields, $supervisor);
        self::assertSame(2, $visible());
        self::assertSame(2, $counted());
    }

    public function testAcceptedFilesArePublishedAndTheListOpensAsItWas(): void
    {
        $waiting = $this->file('Waiting', 3);
        $published = $this->file('Published', 2);

        $response = $this->postForm('/admin/downloads/bulk', [
            'bulk_action' => 'publish',
            'ids'         => [(string) $waiting, (string) $published],
            'back'        => self::LIST,
            'confirmed'   => '1',
        ], FunctionalUserFactory::createSupervisor());

        self::assertSame(self::LIST, $response->headers->get('Location'));
        self::assertSame(2, DownloadFile::query()->whereKey($waiting)->value('type'));
        self::assertSame(2, DownloadCategory::query()->whereKey($this->section)->value('total'), 'The counters follow: the accepted file and the one published before.');
    }

    public function testDeletedFilesGoWithWhatIsOnTheDisk(): void
    {
        $first = $this->file('First', 2);
        $second = $this->file('Second', 2);

        $this->postForm('/admin/downloads/bulk', [
            'bulk_action' => 'delete',
            'ids'         => [(string) $first, (string) $second],
            'back'        => 'https://example.com/',
            'confirmed'   => '1',
        ], FunctionalUserFactory::createSupervisor());

        self::assertFalse(DownloadFile::query()->whereKey([$first, $second])->exists());
        self::assertFileDoesNotExist($this->directory . '/first.zip');
        // The files were never counted: the unsigned counter stays at zero instead of failing.
        self::assertSame(0, (int) DownloadCategory::query()->whereKey($this->section)->value('total'));
    }

    public function testFilesAreMovedOnlyByWhoeverMayMoveFiles(): void
    {
        mkdir($this->directory . '/target');
        $target = Fixture::insert('download__category', ['name' => 'target', 'dir' => $this->directory . '/target', 'rus_name' => 'Target', 'total' => 0]);
        $file = $this->file('Moved', 2);
        $fields = ['bulk_action' => 'move', 'target_section' => (string) $target, 'ids' => [(string) $file], 'confirmed' => '1'];

        $refused = $this->postForm('/admin/downloads/bulk', $fields, $this->moderator());
        self::assertSame(200, $refused->getStatusCode(), 'A dialog says why.');
        self::assertSame($this->section, DownloadFile::query()->whereKey($file)->value('refid'));

        $moved = $this->postForm('/admin/downloads/bulk', $fields, FunctionalUserFactory::createSupervisor());
        self::assertSame('/admin/downloads', $moved->headers->get('Location'), 'Nothing but the list is led back to.');
        self::assertSame($target, DownloadFile::query()->whereKey($file)->value('refid'));
        self::assertFileExists($this->directory . '/target/moved.zip');
        self::assertSame(1, DownloadCategory::query()->whereKey($target)->value('total'));
    }

    public function testAChoiceWithoutFilesOrActionIsRefused(): void
    {
        $file = $this->file('Kept', 2);

        foreach ([['bulk_action' => 'delete'], ['bulk_action' => 'burn', 'ids' => [(string) $file]]] as $fields) {
            $response = $this->postForm('/admin/downloads/bulk', $fields + ['confirmed' => '1'], FunctionalUserFactory::createSupervisor());

            self::assertSame(200, $response->getStatusCode());
            self::assertNotNull(HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR)->querySelector('.modal-body .alert-danger'));
        }
        self::assertTrue(DownloadFile::query()->whereKey($file)->exists());
    }

    private function file(string $title, int $type): int
    {
        $name = strtolower($title) . '.zip';
        file_put_contents($this->directory . '/' . $name, $title);

        return Fixture::insert('download__files', ['type' => $type, 'refid' => $this->section, 'name' => $name, 'dir' => $this->directory, 'rus_name' => $title]);
    }

    private function moderator(): User
    {
        return FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, DownloadsPermissions::MODERATE]);
    }

    private function page(string $uri, User $user): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->handleRequest($uri, cookies: $this->actingAs($user))->getContent(), LIBXML_NOERROR);
    }

    /** @return list<string> */
    private function names(HTMLDocument $dialog): array
    {
        $names = [];
        foreach ($dialog->querySelectorAll('.admin-bulk-names li') as $item) {
            // The title is the first text of the item; a badge may follow it.
            $names[] = trim((string) $item->firstChild?->textContent);
        }

        return $names;
    }
}
