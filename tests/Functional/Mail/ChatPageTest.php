<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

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

        $this->withConfig(['mail' => ['chat_enabled' => true]], function () use ($alice, $bob, $outsider): void {
            $bobCookies = $this->actingAs($bob);
            $index = $this->handleRequest('/mail/chat', cookies: $bobCookies, catch: false);
            self::assertSame(200, $index->getStatusCode());
            self::assertStringContainsString('A private hello', (string) $index->getContent());

            $history = $this->handleRequest('/mail/chat/' . $alice->id, cookies: $bobCookies, catch: false);
            self::assertSame(200, $history->getStatusCode());
            self::assertStringContainsString('A private hello', (string) $history->getContent());

            $response = $this->handleRequest('/mail/chat/' . $alice->id, cookies: $this->actingAs($outsider), catch: false);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringNotContainsString('A private hello', (string) $response->getContent());
        });
    }
}
