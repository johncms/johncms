<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The queue of the moderators in the panel: it asks for the entrance and the permission of the
 * module, a file is accepted by a form, and deleting one or accepting them all goes through a
 * dialog of the panel.
 */
final class DownloadsAdminModerationTest extends FunctionalTestCase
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
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function testThePanelRequiresBothPermissions(): void
    {
        $response = $this->handleRequest('/admin/downloads/moderation', cookies: $this->actingAs($this->moderator));
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest('/admin/downloads/moderation/999999/delete', cookies: $this->actingAs($this->moderator))->getStatusCode());

        $downloadsModerator = FunctionalUserFactory::createWithPermissions([DownloadsPermissions::MODERATE]);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest('/admin/downloads/moderation', cookies: $this->actingAs($downloadsModerator))->getStatusCode());
    }

    public function testTheQueueListsFilesAndAcceptsOneByPost(): void
    {
        $id = $this->pendingFile('waiting.zip', 'Waiting');
        $body = (string) $this->handleRequest('/admin/downloads/moderation', cookies: $this->actingAs($this->moderator))->getContent();
        self::assertStringContainsString('Waiting', $body);

        $response = $this->postForm('/admin/downloads/moderation/' . $id . '/accept', [], $this->moderator);
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame(2, DownloadFile::query()->whereKey($id)->value('type'));
    }

    public function testDeletingAFileGoesThroughTheDialogOfThePanel(): void
    {
        file_put_contents($this->directory . '/remove.zip', 'file');
        $id = $this->pendingFile('remove.zip', 'Remove');
        $dialog = $this->handleRequest('/admin/downloads/moderation/' . $id . '/delete', cookies: $this->actingAs($this->moderator));
        self::assertSame(Response::HTTP_OK, $dialog->getStatusCode());
        self::assertStringContainsString('Remove', (string) $dialog->getContent(), 'The dialog names the file.');
        self::assertTrue(DownloadFile::query()->whereKey($id)->exists(), 'Opening the dialog deletes nothing.');

        $response = $this->postForm('/admin/downloads/moderation/' . $id . '/delete', [], $this->moderator);
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertFalse(DownloadFile::query()->whereKey($id)->exists());
        self::assertFileDoesNotExist($this->directory . '/remove.zip');
    }

    public function testTheWholeQueueIsAcceptedAfterADialog(): void
    {
        $first = $this->pendingFile('first.zip', 'First');
        $second = $this->pendingFile('second.zip', 'Second');
        $body = (string) $this->handleRequest('/admin/downloads/moderation', cookies: $this->actingAs($this->moderator))->getContent();
        self::assertStringContainsString('href="/admin/downloads/moderation/accept-all" data-admin-modal', $body);

        $this->handleRequest('/admin/downloads/moderation/accept-all', cookies: $this->actingAs($this->moderator));
        self::assertSame(3, DownloadFile::query()->whereKey($first)->value('type'), 'Opening the dialog accepts nothing.');

        $this->postForm('/admin/downloads/moderation/accept-all', [], $this->moderator);
        self::assertSame(2, DownloadFile::query()->whereKey($first)->value('type'));
        self::assertSame(2, DownloadFile::query()->whereKey($second)->value('type'));
    }

    private function pendingFile(string $filename, string $title): int
    {
        return Fixture::insert('download__files', ['type' => 3, 'name' => $filename, 'dir' => $this->directory, 'rus_name' => $title]);
    }
}
