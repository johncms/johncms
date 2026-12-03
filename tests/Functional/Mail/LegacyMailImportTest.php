<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Mail\Domain\DTO\DialogMessageDTO;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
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
}
