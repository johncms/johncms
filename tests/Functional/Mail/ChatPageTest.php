<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class ChatPageTest extends FunctionalTestCase
{
    public function testTheConversationAndItsPreviewAreVisibleOnlyToParticipants(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $outsider = FunctionalUserFactory::create();
        di(DialogRepositoryInterface::class)->append($alice->id, $bob->id, 'A private hello', time());

        $bobCookies = $this->actingAs($bob);
        $index = $this->handleRequest('/mail', cookies: $bobCookies, catch: false);
        self::assertSame(200, $index->getStatusCode());
        self::assertStringContainsString('A private hello', (string) $index->getContent());

        $history = $this->handleRequest('/mail/' . $alice->id, cookies: $bobCookies, catch: false);
        self::assertSame(200, $history->getStatusCode());
        self::assertStringContainsString('A private hello', (string) $history->getContent());

        $response = $this->handleRequest('/mail/' . $alice->id, cookies: $this->actingAs($outsider), catch: false);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('A private hello', (string) $response->getContent());
    }

    public function testOpeningAConversationReadsWhatItShows(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $dialogs = di(DialogRepositoryInterface::class);
        $dialogs->append($alice->id, $bob->id, 'A private hello', time());
        self::assertSame(1, $dialogs->unreadCount($bob->id));

        $page = $this->handleRequest('/mail/' . $alice->id, cookies: $this->actingAs($bob), catch: false);
        self::assertSame(200, $page->getStatusCode());
        self::assertSame(0, $dialogs->unreadCount($bob->id));
    }

    public function testUpdatesAdvanceReadStateAndReturnEditsToAnOpenChat(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $dialogs = di(DialogRepositoryInterface::class);
        $message = $dialogs->append($alice->id, $bob->id, 'A private hello', time());
        $dialogId = (int) $dialogs->findDialogId($alice->id, $bob->id);

        $bobCookies = $this->actingAs($bob);
        $aliceCookies = $this->actingAs($alice);
        $url = '/mail/' . $alice->id;
        $poll = fn (array $data) => $this->handleRequest(
            $url . '/updates?from=-1',
            'POST',
            $this->withCsrfToken($data),
            cookies: $bobCookies,
            catch: false,
        );
        $change = fn (array $cookies, int $peerId, array $data) => $this->handleRequest(
            '/mail/' . $peerId . '/change',
            'POST',
            $this->withCsrfToken($data),
            cookies: $cookies,
            catch: false,
        );

        self::assertSame(200, $poll([])->getStatusCode());
        self::assertSame($message, $dialogs->firstUnread($dialogId, $bob->id));
        $seen = $poll(['seen' => (string) $message]);
        self::assertSame(200, $seen->getStatusCode());
        $snapshot = json_decode((string) $seen->getContent(), true);
        self::assertNull($dialogs->firstUnread($dialogId, $bob->id));
        self::assertSame(204, $poll(['cursor' => $snapshot['cursor']])->getStatusCode());

        $edit = ['action' => 'edit', 'message_id' => (string) $message];
        self::assertSame(422, $change($bobCookies, $alice->id, $edit + ['text' => 'Edited by another user'])->getStatusCode());
        self::assertSame(303, $change($aliceCookies, $bob->id, $edit + ['text' => 'Second version'])->getStatusCode());
        $edited = $poll(['cursor' => $snapshot['cursor']]);
        self::assertSame(200, $edited->getStatusCode());
        self::assertStringContainsString('Second version', (string) $edited->getContent());

        $delete = ['action' => 'delete', 'message_id' => (string) $message];
        self::assertSame(303, $change($aliceCookies, $bob->id, $delete)->getStatusCode());
        self::assertStringNotContainsString('Second version', (string) $poll(['cursor' => $snapshot['cursor']])->getContent());

        $nearDeadline = (string) $dialogs->append($alice->id, $bob->id, 'Still editable', time() - 86395);
        self::assertSame(303, $change($aliceCookies, $bob->id, ['action' => 'edit', 'message_id' => $nearDeadline, 'text' => 'Just in time'])->getStatusCode());
        self::assertSame(303, $change($aliceCookies, $bob->id, ['action' => 'delete', 'message_id' => $nearDeadline])->getStatusCode());

        $past = (string) $dialogs->append($alice->id, $bob->id, 'Too old to edit', time() - 86401);
        $expired = $change($aliceCookies, $bob->id, ['action' => 'edit', 'message_id' => $past, 'text' => 'Replacement']);
        self::assertSame(422, $expired->getStatusCode());
        self::assertMatchesRegularExpression('/data-mail-error >[^<]+</', (string) $expired->getContent());
        self::assertSame(422, $change($aliceCookies, $bob->id, ['action' => 'delete', 'message_id' => $past])->getStatusCode());
        self::assertSame(422, $change($aliceCookies, $bob->id, ['action' => 'unknown', 'message_id' => $past])->getStatusCode());

        $poll(['seen' => $past]);
        self::assertNull($dialogs->firstUnread($dialogId, $bob->id));

        $offscreen = $dialogs->append($alice->id, $bob->id, 'Incoming before a long string of replies', time());
        for ($i = 0; $i < 31; ++$i) {
            $dialogs->append($bob->id, $alice->id, 'Reply ' . $i, time());
        }
        self::assertSame($offscreen, $dialogs->firstUnread($dialogId, $bob->id));
        $tail = $poll(['read_latest' => '1']);
        self::assertStringNotContainsString('Incoming before a long string of replies', json_decode((string) $tail->getContent(), true)['messages']);
        self::assertNull($dialogs->firstUnread($dialogId, $bob->id));
    }

    public function testSendingHonorsPrivacyAndBlockingInBothDirections(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $bob->update(['set_mail' => ['access' => 2]]);
        $contact = di(ContactRepositoryInterface::class);

        $uri = '/mail/' . $bob->id;
        $cookies = $this->actingAs($alice);
        $send = fn (string $text) => $this->handleRequest(
            $uri,
            'POST',
            $this->withCsrfToken(['text' => $text]),
            cookies: $cookies,
            catch: false,
        );

        self::assertSame(422, $send('Private message')->getStatusCode());
        $contact->addContact($bob->id, $alice->id, ['friends' => 1]);
        $contact->blockUser($bob->id, $alice->id);
        self::assertSame(422, $send('Recipient blocked the sender')->getStatusCode());
        $contact->unblockUser($bob->id, $alice->id);
        $contact->blockUser($alice->id, $bob->id);
        self::assertSame(422, $send('Sender blocked the recipient')->getStatusCode());
        $contact->unblockUser($alice->id, $bob->id);
        self::assertSame(303, $send('Allowed after unblocking')->getStatusCode());
    }

    public function testAMessageLongerThanTheLimitIsRefusedWithItsDraftKept(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $send = fn (string $text) => $this->handleRequest(
            '/mail/' . $bob->id,
            'POST',
            $this->withCsrfToken(['text' => $text]),
            cookies: $this->actingAs($alice),
            catch: false,
        );

        $refused = $send(str_repeat('a', MessagePolicy::MAX_LENGTH) . 'tail-of-the-draft');
        self::assertSame(422, $refused->getStatusCode());
        self::assertStringContainsString('tail-of-the-draft', (string) $refused->getContent());
        self::assertSame(303, $send(str_repeat('a', MessagePolicy::MAX_LENGTH))->getStatusCode());
    }
}
