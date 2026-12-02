<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Illuminate\Database\Capsule\Manager as Capsule;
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
}
