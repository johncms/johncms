<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Domain\DTO\DialogMessageDTO;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
use Johncms\Modules\Mail\Install\Installer;
use Johncms\Updates\SystemOperationContext;
use Johncms\Updates\SystemUpdateStateInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class LegacyMailImportTest extends FunctionalTestCase
{
    public function testTheImportResumesWithoutLosingOrderOrRestoringHiddenMessages(): void
    {
        $alice = FunctionalUserFactory::create()->id;
        $bob = FunctionalUserFactory::create()->id;
        $source = ['user_id' => $alice, 'from_id' => $bob, 'time' => 100];
        Fixture::insert('cms_mail', ['text' => 'First'] + $source);
        Fixture::insert('cms_mail', ['text' => 'Second', 'read' => 1, 'delete' => $bob] + $source);
        Fixture::insert('cms_mail', ['text' => 'Third', 'file_name' => 'missing-legacy-test.txt'] + $source);
        Fixture::insert('cms_mail', ['text' => 'System', 'sys' => 1] + $source);
        Fixture::insert('cms_mail', ['text' => 'Spam', 'spam' => 1] + $source);

        $migration = di(LegacyMailImportRepositoryInterface::class);
        $report = $migration->run();
        self::assertSame(3, $report['imported']);
        self::assertSame(1, $report['system']);
        self::assertSame(1, $report['spam']);
        self::assertSame(1, $report['missing_files']);
        self::assertSame($report, $migration->run());
        self::assertSame(3, Capsule::table('mail_messages')->count());

        $dialogs = di(DialogRepositoryInterface::class);
        $dialogId = (int) $dialogs->findDialogId($alice, $bob);
        $texts = static fn (array $messages): array => array_map(static fn (DialogMessageDTO $message): string => $message->text, $messages);
        self::assertSame(['Third', 'First'], $texts($dialogs->getHistory($dialogId, $bob, 0, 0, 30)));
        self::assertSame(['Third', 'Second', 'First'], $texts($dialogs->getHistory($dialogId, $alice, 0, 0, 30)));
        self::assertSame(['dialogs' => 1, 'unread' => 1, 'files' => 0], $dialogs->counts($bob));
        self::assertSame(['dialogs' => 1, 'unread' => 0, 'files' => 0], $dialogs->counts($alice));
        $thirdId = (int) Capsule::table('mail_messages')->where('text', 'Third')->value('id');
        self::assertSame($thirdId, $dialogs->firstUnread($dialogId, $bob));
    }

    public function testTheUpdateHookImportsOnceAndReportsWhatItDid(): void
    {
        $alice = FunctionalUserFactory::create()->id;
        $bob = FunctionalUserFactory::create()->id;
        Fixture::insert('cms_mail', ['user_id' => $alice, 'from_id' => $bob, 'time' => 100, 'text' => 'Kept from 9.9']);
        $context = di(SystemOperationContext::class);
        $update = static function () use ($context): array {
            $messages = [];
            $context->runTrusted(
                static fn () => (new Installer('mail'))->update('9.9.0', CMS_VERSION),
                static function (string $message) use (&$messages): void {
                    $messages[] = $message;
                },
            );

            return $messages;
        };

        $first = $update();
        self::assertCount(1, $first);
        self::assertStringContainsString('1 imported', $first[0]);
        $update();
        self::assertSame(['Kept from 9.9'], Capsule::table('mail_messages')->pluck('text')->all());
    }

    public function testTheMailIsClosedUntilItsUpdateCompletes(): void
    {
        $cookies = $this->actingAs(FunctionalUserFactory::create());
        $state = $this->container()->get(SystemUpdateStateInterface::class);

        $state->begin('johncms/forum');
        self::assertSame(200, $this->handleRequest('/mail', cookies: $cookies)->getStatusCode());
        $state->begin('johncms/mail');
        try {
            self::assertSame(503, $this->handleRequest('/mail', cookies: $cookies)->getStatusCode());
        } finally {
            $state->complete();
        }
        self::assertSame(200, $this->handleRequest('/mail', cookies: $cookies)->getStatusCode());
    }

    public function testTheOldAttachmentDirectoryIsDeletedOnceEverythingIsImported(): void
    {
        $directory = UPLOAD_PATH . 'mail/';
        self::assertDirectoryDoesNotExist($directory, 'A real legacy directory must not be touched by the suite.');
        mkdir($directory . 'nested', 0777, true);
        file_put_contents($directory . 'shared.txt', 'Shared by two letters');
        file_put_contents($directory . 'orphan.txt', 'No letter points here');
        file_put_contents($directory . 'nested/index.php', '<?php');

        try {
            $alice = FunctionalUserFactory::create()->id;
            $bob = FunctionalUserFactory::create()->id;
            $letter = ['user_id' => $alice, 'from_id' => $bob, 'file_name' => 'shared.txt', 'size' => 21];
            Fixture::insert('cms_mail', ['text' => 'One', 'time' => 100] + $letter);
            Fixture::insert('cms_mail', ['text' => 'Two', 'time' => 200] + $letter);

            $import = di(LegacyMailImportRepositoryInterface::class);
            $report = $import->run();

            self::assertSame(0, $report['missing_files']);
            self::assertSame(3, $report['removed_files']);
            self::assertDirectoryDoesNotExist($directory);
            $fileIds = Capsule::table('mail_messages')->orderBy('id')->pluck('file_id')->all();
            self::assertCount(2, array_filter($fileIds));
            foreach ($fileIds as $fileId) {
                $copy = di(FileStore::class)->openStream((int) $fileId);
                self::assertNotNull($copy);
                self::assertSame('Shared by two letters', stream_get_contents($copy->stream));
                fclose($copy->stream);
            }
            self::assertSame($report, $import->run());
        } finally {
            if (is_dir($directory)) {
                foreach (['shared.txt', 'orphan.txt', 'nested/index.php'] as $file) {
                    @unlink($directory . $file);
                }
                @rmdir($directory . 'nested');
                @rmdir($directory);
            }
        }
    }
}
