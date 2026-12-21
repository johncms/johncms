<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The queue of the moderators is the list of the files narrowed to those waiting: the list tells
 * how many wait and leads there, a file is accepted from its row and the whole queue after a
 * dialog of the panel. The page of its own is gone.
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

    public function testThePageOfTheQueueIsGone(): void
    {
        self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest('/admin/downloads/moderation', cookies: $this->actingAs($this->moderator))->getStatusCode());
    }

    public function testTheListTellsHowManyWaitAndLeadsToThem(): void
    {
        $this->pendingFile('waiting.zip', 'Waiting');
        $this->pendingFile('another.zip', 'Another');

        $list = $this->document('/admin/downloads');
        $queue = $list->querySelector('.admin-downloads-queue');
        self::assertNotNull($queue);
        self::assertStringContainsString('2', (string) $queue->textContent);
        self::assertNotNull($queue->querySelector('a[href="/admin/downloads?status=awaiting"]'));

        $shown = $this->document('/admin/downloads?status=awaiting')->querySelector('.admin-downloads-queue');
        self::assertNotNull($shown);
        self::assertNotNull($shown->querySelector('a[href="/admin/downloads/files/accept-all"][data-admin-modal]'), 'Shown, the queue is accepted at once.');
        self::assertNull($shown->querySelector('a[href="/admin/downloads?status=awaiting"]'));
    }

    public function testNothingIsSaidWhenNothingWaits(): void
    {
        Fixture::insert('download__files', ['type' => 2, 'name' => 'done.zip', 'dir' => $this->directory, 'rus_name' => 'Done']);

        self::assertNull($this->document('/admin/downloads')->querySelector('.admin-downloads-queue'));
    }

    public function testAFileIsAcceptedFromItsRow(): void
    {
        $id = $this->pendingFile('waiting.zip', 'Waiting');

        $response = $this->postForm('/admin/downloads/files/' . $id . '/accept', [], $this->moderator);

        self::assertSame('/admin/downloads?status=awaiting', $response->headers->get('Location'), 'Without a list to return to, the queue.');
        self::assertSame(2, DownloadFile::query()->whereKey($id)->value('type'));
    }

    public function testTheWholeQueueIsAcceptedAfterADialog(): void
    {
        $first = $this->pendingFile('first.zip', 'First');
        $second = $this->pendingFile('second.zip', 'Second');

        $dialog = $this->handleRequest('/admin/downloads/files/accept-all', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], cookies: $this->actingAs($this->moderator));
        self::assertStringContainsString('action="/admin/downloads/files/accept-all"', (string) $dialog->getContent());
        self::assertSame(3, DownloadFile::query()->whereKey($first)->value('type'), 'Opening the dialog accepts nothing.');

        $response = $this->postForm('/admin/downloads/files/accept-all', [], $this->moderator);
        self::assertSame('/admin/downloads', $response->headers->get('Location'));
        self::assertSame(2, DownloadFile::query()->whereKey($first)->value('type'));
        self::assertSame(2, DownloadFile::query()->whereKey($second)->value('type'));
    }

    public function testAHiddenFileIsNotInTheQueueAndIsPublishedAgain(): void
    {
        $published = Fixture::insert('download__files', ['type' => 2, 'name' => 'done.zip', 'dir' => $this->directory, 'rus_name' => 'Done']);
        $declined = $this->pendingFile('waiting.zip', 'Waiting');
        $page = '/admin/downloads/files/' . $published;

        $form = $this->document($page)->querySelector('.admin-page__actions form');
        self::assertSame($page . '/hide', $form?->getAttribute('action'));
        self::assertSame($page, $this->postForm($page . '/hide', ['back' => $page], $this->moderator)->headers->get('Location'));
        self::assertSame('/admin/downloads', $this->postForm('/admin/downloads/files/' . $declined . '/hide', [], $this->moderator)->headers->get('Location'));

        $files = di(DownloadFileRepositoryInterface::class);
        self::assertSame(0, $files->countAwaitingModeration());
        self::assertCount(0, $files->getAwaitingModeration(10, 0));
        $list = $this->document('/admin/downloads?status=hidden');
        self::assertNull($list->querySelector('.admin-downloads-queue'));
        self::assertCount(2, $list->querySelectorAll('.badge.bg-secondary-subtle'));
        self::assertCount(0, $this->document('/admin/downloads?status=published')->querySelectorAll('.admin-list-name'));
        self::assertCount(0, $this->document('/admin/downloads?status=awaiting')->querySelectorAll('.admin-list-name'));

        $this->postForm('/admin/downloads/files/accept-all', [], $this->moderator);
        self::assertSame(2, DownloadFile::query()->where('active', 0)->count(), 'Accepting the queue leaves the hidden files alone.');

        $form = $this->document($page)->querySelector('form.admin-downloads-queue');
        self::assertSame($page . '/accept', $form?->getAttribute('action'));
        $this->postForm($page . '/accept', ['back' => $page], $this->moderator);
        self::assertTrue(DownloadFile::query()->findOrFail($published)->isPublished());
    }

    public function testAcceptingAsksThePermissionOfTheModule(): void
    {
        $id = $this->pendingFile('waiting.zip', 'Waiting');
        $staff = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS]);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->postForm('/admin/downloads/files/' . $id . '/accept', [], $staff)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->postForm('/admin/downloads/files/accept-all', [], $staff)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->postForm('/admin/downloads/files/' . $id . '/hide', [], $staff)->getStatusCode());
        self::assertTrue(DownloadFile::query()->findOrFail($id)->isAwaiting());
    }

    private function document(string $uri): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->handleRequest($uri, cookies: $this->actingAs($this->moderator))->getContent(), LIBXML_NOERROR);
    }

    private function pendingFile(string $filename, string $title): int
    {
        return Fixture::insert('download__files', ['type' => 3, 'name' => $filename, 'dir' => $this->directory, 'rus_name' => $title]);
    }
}
