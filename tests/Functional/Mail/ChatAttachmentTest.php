<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class ChatAttachmentTest extends FunctionalTestCase
{
    public function testTheUploadLimitAndPrivateAttachmentAccess(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $outsider = FunctionalUserFactory::create();
        $path = tempnam(sys_get_temp_dir(), 'mail-test-');
        self::assertIsString($path);

        try {
            $this->withConfig(['johncms' => ['flsz' => 1]], function () use ($alice, $bob, $outsider, $path): void {
                $uri = '/mail/' . $bob->id;
                $cookies = $this->actingAs($alice);
                file_put_contents($path, random_bytes(1025));
                $post = fn () => $this->handleRequest(
                    $uri,
                    'POST',
                    $this->withCsrfToken(['text' => 'A draft']),
                    cookies: $cookies,
                    files: ['attachment' => new UploadedFile($path, 'note.txt', 'text/plain', UPLOAD_ERR_OK, true)],
                    catch: false,
                );

                $rejected = $post();
                self::assertSame(422, $rejected->getStatusCode());
                self::assertStringContainsString('A draft', (string) $rejected->getContent());

                file_put_contents($path, random_bytes(1024));
                clearstatcache(true, $path);
                self::assertSame(303, $post()->getStatusCode());
                $message = Capsule::table('mail_messages')->where('author_id', $alice->id)->first();
                self::assertNotNull($message);
                $store = di(FileStore::class);
                $fileId = (int) $message->file_id;
                try {
                    self::assertSame('', $store->find($fileId)?->url);
                    self::assertSame(404, $this->handleRequest('/file/' . $fileId)->getStatusCode());
                    $download = '/mail/attachment/' . $message->id;
                    $bobCookies = $this->actingAs($bob);
                    $response = $this->handleRequest($download, cookies: $bobCookies);
                    self::assertSame(200, $response->getStatusCode());
                    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
                    self::assertSame(404, $this->handleRequest($download, cookies: $this->actingAs($outsider))->getStatusCode());

                    $dialogs = di(DialogRepositoryInterface::class);
                    $dialogs->clear((int) $message->dialog_id, $bob->id);
                    self::assertSame(404, $this->handleRequest($download, cookies: $bobCookies)->getStatusCode());

                    $aliceCookies = $this->actingAs($alice);
                    self::assertSame(200, $this->handleRequest($download, cookies: $aliceCookies)->getStatusCode());
                    $dialogs->markDeleted((int) $message->dialog_id, (int) $message->id, time());
                    self::assertSame(404, $this->handleRequest($download, cookies: $aliceCookies)->getStatusCode());
                    self::assertSame(404, $this->handleRequest($download, cookies: $bobCookies)->getStatusCode());
                } finally {
                    $store->delete($fileId);
                }
            });
        } finally {
            unlink($path);
        }
    }

    public function testTheFilesPageLeadsToTheConversationAtTheFileForBothParticipants(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $path = tempnam(sys_get_temp_dir(), 'mail-test-');
        self::assertIsString($path);
        file_put_contents($path, 'Notes');
        $store = di(FileStore::class);
        $file = $store->storeLocalFile(localPath: $path, directory: 'attachments', name: 'notes.txt', disk: 'mail');

        try {
            $messageId = di(DialogRepositoryInterface::class)->append($alice->id, $bob->id, 'The notes', time(), $file->id);
            foreach ([[$alice, $bob], [$bob, $alice]] as [$viewer, $peer]) {
                $cookies = $this->actingAs($viewer);
                $page = (string) $this->handleRequest('/mail/files', cookies: $cookies)->getContent();
                $link = '/mail/' . $peer->id . '?from=' . $messageId;
                self::assertStringContainsString('href="' . $link . '"', $page);
                self::assertSame(200, $this->handleRequest($link, cookies: $cookies)->getStatusCode());
            }
        } finally {
            $store->delete($file->id);
            unlink($path);
        }
    }
}
