<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Mail\Domain\DTO\DialogSummaryDTO;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class DialogRepositoryTest extends FunctionalTestCase
{
    public function testThePairSharesOneDialogueWithIndependentReadAndClearBoundaries(): void
    {
        $alice = FunctionalUserFactory::create()->id;
        $bob = FunctionalUserFactory::create()->id;
        $outsider = FunctionalUserFactory::create()->id;
        $repository = di(DialogRepositoryInterface::class);
        $first = $repository->append($alice, $bob, 'Hello', 100);
        $second = $repository->append($alice, $bob, 'Are you there?', 100);
        $reply = $repository->append($bob, $alice, 'Yes', 100);

        $dialogs = Capsule::table('mail_dialogs')->get();
        self::assertCount(1, $dialogs);
        $dialogId = (int) $dialogs->sole()->id;
        self::assertSame(2, Capsule::table('mail_dialog_members')->where('dialog_id', $dialogId)->count());
        $bobState = Capsule::table('mail_dialog_members')->where('dialog_id', $dialogId)->where('user_id', $bob);
        $aliceState = Capsule::table('mail_dialog_members')->where('dialog_id', $dialogId)->where('user_id', $alice);

        $repository->markRead($dialogId, $alice, $first);
        $repository->markRead($dialogId, $outsider, $first);
        self::assertNull($aliceState->value('last_read_message_id'));
        self::assertNull($bobState->value('last_read_message_id'));

        $repository->markRead($dialogId, $bob, $second);
        $repository->markRead($dialogId, $bob, $first);
        $repository->markRead($dialogId, $bob, $reply);
        self::assertEquals($second, $bobState->value('last_read_message_id'));

        $repository->clear($dialogId, $bob);
        self::assertEquals($reply, $bobState->value('cleared_through_message_id'));
        self::assertNull($aliceState->value('cleared_through_message_id'));

        $newMessage = $repository->append($alice, $bob, 'Good morning', 101);
        self::assertGreaterThan($reply, $newMessage);
        self::assertEquals($reply, $bobState->value('cleared_through_message_id'));
    }

    public function testTheListStateFollowsWhatEachParticipantCanSee(): void
    {
        $alice = FunctionalUserFactory::create()->id;
        $bob = FunctionalUserFactory::create()->id;
        $carol = FunctionalUserFactory::create()->id;
        $repository = di(DialogRepositoryInterface::class);

        $first = $repository->append($alice, $bob, 'One', time());
        $second = $repository->append($alice, $bob, 'Two', time());
        $repository->append($carol, $bob, 'From Carol', time());
        $dialogId = (int) $repository->findDialogId($alice, $bob);
        $texts = static fn (array $list): array => array_map(static fn (DialogSummaryDTO $dialog): string => $dialog->lastMessage->text, $list);
        $unread = static fn (array $list): array => array_map(static fn (DialogSummaryDTO $dialog): int => $dialog->unread, $list);

        self::assertSame(['dialogs' => 2, 'unread' => 3, 'files' => 0], $repository->counts($bob));
        self::assertSame(0, $repository->unreadCount($alice));
        self::assertSame(['From Carol', 'Two'], $texts($repository->getList($bob, 0, 30)));
        self::assertSame([1, 2], $unread($repository->getList($bob, 0, 30)));

        $repository->markRead($dialogId, $bob, $first);
        self::assertSame(2, $repository->unreadCount($bob));

        // Hiding the latest message shows the one before it in the list and drops it from unread.
        $repository->hide($dialogId, $bob, $second);
        self::assertSame(1, $repository->unreadCount($bob));
        self::assertSame('One', $this->row($repository->getList($bob, 0, 30), $alice)->lastMessage->text);
        self::assertSame('Two', $this->row($repository->getList($alice, 0, 30), $bob)->lastMessage->text);

        // Deleting for both participants keeps the place in the list but is no longer unread.
        $third = $repository->append($alice, $bob, 'Three', time());
        self::assertSame(2, $repository->unreadCount($bob));
        $repository->markDeleted($dialogId, $third, time());
        self::assertSame(1, $repository->unreadCount($bob));
        self::assertTrue($this->row($repository->getList($bob, 0, 30), $alice)->lastMessage->isDeleted());

        // Clearing takes the conversation out of the list of that participant only.
        $repository->clear($dialogId, $bob);
        self::assertSame(['From Carol'], $texts($repository->getList($bob, 0, 30)));
        self::assertCount(1, $repository->getList($alice, 0, 30));
        self::assertSame(1, $repository->unreadCount($bob));
    }

    public function testTheCursorMovesOnlyWhenSomethingTheUserSeesChanges(): void
    {
        $alice = FunctionalUserFactory::create()->id;
        $bob = FunctionalUserFactory::create()->id;
        $repository = di(DialogRepositoryInterface::class);
        $message = $repository->append($alice, $bob, 'Hello', time());
        $dialogId = (int) $repository->findDialogId($alice, $bob);

        $alicesView = $repository->changesCursor($alice);
        self::assertSame($alicesView, $repository->changesCursor($alice));

        // The author sees the message read.
        $repository->markRead($dialogId, $bob, $message);
        self::assertNotSame($alicesView, $alicesView = $repository->changesCursor($alice));

        // Hiding a message changes the view of the one who hid it only.
        $bobsView = $repository->changesCursor($bob);
        $repository->hide($dialogId, $bob, $message);
        self::assertNotSame($bobsView, $repository->changesCursor($bob));
        self::assertSame($alicesView, $repository->changesCursor($alice));

        $repository->updateText($dialogId, $message, 'Hello again', time());
        self::assertNotSame($alicesView, $repository->changesCursor($alice));
    }

    /** @param list<DialogSummaryDTO> $rows */
    private function row(array $rows, int $peerId): DialogSummaryDTO
    {
        foreach ($rows as $row) {
            if ($row->peerId === $peerId) {
                return $row;
            }
        }

        self::fail('The conversation with ' . $peerId . ' is not listed.');
    }
}
