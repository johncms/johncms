<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class ChatPageTest extends FunctionalTestCase
{
    public function testEverySectionOfTheMessagesHasOneHeading(): void
    {
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        foreach (['/mail', '/mail/files', '/mail/blocklist'] as $url) {
            $response = $this->handleRequest($url, cookies: $cookies, catch: false);
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

            self::assertCount(1, $page->querySelectorAll('h1'), $url);
        }
    }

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

    public function testTheScrollButtonDoesNotCoverTheFormOfAnOpenConversation(): void
    {
        $alice = FunctionalUserFactory::create();
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        foreach (['/mail' => 1, '/mail?new=1' => 1, '/mail/' . $alice->id => 0] as $url => $buttons) {
            $response = $this->handleRequest($url, cookies: $cookies, catch: false);
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

            self::assertCount($buttons, $page->querySelectorAll('.to-top'), $url);
        }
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
        // 2 is "only friends" of 9.x: it closes the mail to strangers as 1 does
        $bob->update(['set_mail' => ['access' => 2]]);
        $blocklist = di(BlocklistRepositoryInterface::class);

        $aliceCookies = $this->actingAs($alice);
        $send = fn (string $text, array $cookies, int $to) => $this->handleRequest(
            '/mail/' . $to,
            'POST',
            $this->withCsrfToken(['text' => $text]),
            cookies: $cookies,
            catch: false,
        );

        self::assertSame(422, $send('A stranger writes first', $aliceCookies, $bob->id)->getStatusCode());
        self::assertSame(303, $send('Bob starts the conversation', $this->actingAs($bob), $alice->id)->getStatusCode());
        $aliceCookies = $this->actingAs($alice);
        self::assertSame(303, $send('Now Alice may answer', $aliceCookies, $bob->id)->getStatusCode());

        $blocklist->block($bob->id, $alice->id);
        self::assertSame(422, $send('Recipient blocked the sender', $aliceCookies, $bob->id)->getStatusCode());
        $blocklist->unblock($bob->id, $alice->id);
        $blocklist->block($alice->id, $bob->id);
        self::assertSame(422, $send('Sender blocked the recipient', $aliceCookies, $bob->id)->getStatusCode());
        $blocklist->unblock($alice->id, $bob->id);
        Capsule::table('users')->where('id', $alice->id)->update(['lastpost' => 0]);
        self::assertSame(303, $send('Allowed after unblocking', $aliceCookies, $bob->id)->getStatusCode());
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

    public function testTheConversationOpensAtTheFirstUnreadMessageAndKeepsItsLine(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $dialogs = di(DialogRepositoryInterface::class);
        $dialogs->append($bob->id, $alice->id, 'Already answered', time() - 60);
        $first = $dialogs->append($alice->id, $bob->id, 'First unread', time());
        $dialogs->append($alice->id, $bob->id, 'Second unread', time());
        $bobCookies = $this->actingAs($bob);

        $page = (string) $this->handleRequest('/mail/' . $alice->id, cookies: $bobCookies, catch: false)->getContent();
        self::assertSame(1, substr_count($page, 'id="mail-unread"'));
        self::assertLessThan(strpos($page, 'First unread'), strpos($page, 'id="mail-unread"'));
        self::assertStringContainsString('data-unread="' . $first . '"', $page);

        // The updates keep the line the client asks for, now that everything is read.
        $update = $this->handleRequest(
            '/mail/' . $alice->id . '/updates?from=-1&limit=60&unread=' . $first,
            'POST',
            $this->withCsrfToken([]),
            cookies: $bobCookies,
            catch: false,
        );
        $messages = json_decode((string) $update->getContent(), true)['messages'];
        self::assertStringContainsString('id="mail-unread"', $messages);
        self::assertStringContainsString('Already answered', $messages);
    }

    public function testAMessageIsEditedFromTheScriptWithAnAnswerInJson(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $message = di(DialogRepositoryInterface::class)->append($alice->id, $bob->id, 'Typo', time());
        $change = fn (string $text) => $this->handleRequest(
            '/mail/' . $bob->id . '/change',
            'POST',
            $this->withCsrfToken(['action' => 'edit', 'message_id' => (string) $message, 'text' => $text]),
            server: ['HTTP_ACCEPT' => 'application/json'],
            cookies: $this->actingAs($alice),
            catch: false,
        );

        $refused = $change('   ');
        self::assertSame(422, $refused->getStatusCode());
        self::assertArrayHasKey('error', json_decode((string) $refused->getContent(), true));
        $saved = $change('Fixed');
        self::assertSame(['changed' => true], json_decode((string) $saved->getContent(), true));
    }

    public function testTheRecipientSearchFindsUsersByTheStartOfTheName(): void
    {
        $searcher = FunctionalUserFactory::create(['name' => 'Searcher']);
        FunctionalUserFactory::create(['name' => 'Zebra_one']);
        FunctionalUserFactory::create(['name' => 'Zebraone']);
        $cookies = $this->actingAs($searcher);

        $found = (string) $this->handleRequest('/mail/recipients?recipient=Zebra_', cookies: $cookies, catch: false)->getContent();
        self::assertStringContainsString('Zebra_one', $found);
        self::assertStringNotContainsString('Zebraone', $found);

        $page = (string) $this->handleRequest('/mail?new=1', cookies: $cookies, catch: false)->getContent();
        self::assertStringContainsString('data-mail-search', $page);
    }

    public function testABlockedConversationShowsWhyItCannotBeWrittenTo(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $blocklist = di(BlocklistRepositoryInterface::class);
        $aliceCookies = $this->actingAs($alice);
        $page = fn (array $cookies, int $peerId): string => (string) $this->handleRequest('/mail/' . $peerId, cookies: $cookies, catch: false)->getContent();

        $open = $page($aliceCookies, $bob->id);
        self::assertStringContainsString('data-mail-composer', $open);
        self::assertStringContainsString('action="/mail/block/' . $bob->id . '"', $open);
        self::assertStringContainsString('name="back" value="chat"', $open);

        $blocklist->block($alice->id, $bob->id);
        $blocking = $page($aliceCookies, $bob->id);
        self::assertStringNotContainsString('data-mail-composer', $blocking);
        self::assertStringContainsString('site-mail-blocked', $blocking);
        self::assertStringContainsString('action="/mail/unblock/' . $bob->id . '"', $blocking);

        $blocked = $page($this->actingAs($bob), $alice->id);
        self::assertStringNotContainsString('data-mail-composer', $blocked);
        self::assertStringContainsString('site-mail-blocked', $blocked);
        self::assertStringNotContainsString('/mail/unblock/', $blocked);

        $unblock = fn (array $fields) => $this->handleRequest(
            '/mail/unblock/' . $bob->id,
            'POST',
            $this->withCsrfToken($fields),
            cookies: $aliceCookies,
        );
        // Without the answer of the dialog nothing happens
        self::assertNotSame(303, $unblock(['back' => 'chat'])->getStatusCode());
        self::assertTrue($blocklist->isBlocked($alice->id, $bob->id));
        $unblocked = $unblock(['back' => 'chat', 'confirmed' => '1']);
        self::assertSame('/mail/' . $bob->id, $unblocked->headers->get('Location'));
        self::assertStringContainsString('data-mail-composer', $page($aliceCookies, $bob->id));
    }

    public function testBlockingLeadsBackOnlyToThePagesThatOfferIt(): void
    {
        $alice = FunctionalUserFactory::create();
        $bob = FunctionalUserFactory::create();
        $cookies = $this->actingAs($alice);
        $post = fn (string $action, string $back) => $this->handleRequest(
            '/mail/' . $action . '/' . $bob->id,
            'POST',
            $this->withCsrfToken(['back' => $back, 'confirmed' => '1']),
            cookies: $cookies,
        )->headers->get('Location');

        self::assertSame('/profile/' . $bob->id . '/', $post('block', 'profile'));
        self::assertTrue(di(BlocklistRepositoryInterface::class)->isBlocked($alice->id, $bob->id));
        self::assertSame('/mail/blocklist', $post('unblock', 'https://example.com/'));
        self::assertFalse(di(BlocklistRepositoryInterface::class)->isBlocked($alice->id, $bob->id));
        self::assertNotSame(200, $this->handleRequest('/mail/block/' . $bob->id, cookies: $cookies)->getStatusCode());
    }
}
