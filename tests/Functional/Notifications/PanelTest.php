<?php

declare(strict_types=1);

namespace Tests\Functional\Notifications;

use Johncms\Notifications\Notification;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The notifications of the public site in the side panel the bell opens: asked for with
 * X-Requested-With, the list comes as the contents of the panel; opened on its own, as a page.
 */
final class PanelTest extends FunctionalTestCase
{
    private const array XHR = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    public function testThePanelHoldsOnlyOwnEventsAndMarksThemRead(): void
    {
        $member = FunctionalUserFactory::create();
        $ownId = $this->notification($member->id, 'Own event');
        $otherId = $this->notification(FunctionalUserFactory::create()->id, 'Other event');

        $response = $this->handleRequest('/notifications', server: self::XHR, cookies: $this->actingAs($member));

        self::assertSame(200, $response->getStatusCode());
        $body = (string) $response->getContent();
        self::assertStringContainsString('offcanvas-header', $body);
        self::assertStringNotContainsString('<html', $body);
        self::assertStringContainsString('Own event', $body);
        self::assertStringNotContainsString('Other event', $body);
        self::assertStringContainsString('data-site-notifications-unread="0"', $body);
        self::assertStringContainsString('action="/notifications/clear"', $body);
        self::assertNotNull(Notification::query()->withoutGlobalScopes()->findOrFail($ownId)->read_at);
        self::assertNull(Notification::query()->withoutGlobalScopes()->findOrFail($otherId)->read_at);
    }

    public function testOnlyEventsNotSeenBeforeAreMarkedNew(): void
    {
        $member = FunctionalUserFactory::create();
        $this->notification($member->id, 'Fresh event');
        $cookies = $this->actingAs($member);

        $first = (string) $this->handleRequest('/notifications', server: self::XHR, cookies: $cookies)->getContent();
        $second = (string) $this->handleRequest('/notifications', server: self::XHR, cookies: $cookies)->getContent();

        self::assertStringContainsString('site-notifications__event--unread', $first);
        self::assertStringNotContainsString('site-notifications__event--unread', $second);
    }

    public function testEveryPageOfTheSiteHasThePanelForAMember(): void
    {
        $body = (string) $this->handleRequest('/', cookies: $this->actingAs(FunctionalUserFactory::create()))->getContent();

        self::assertStringContainsString('id="site-notifications"', $body);
        self::assertStringContainsString('data-site-notifications-open', $body);
        self::assertStringNotContainsString('id="site-notifications"', (string) $this->handleRequest('/')->getContent());
    }

    public function testAnOpenedPageShowsTheListInTheLayout(): void
    {
        $member = FunctionalUserFactory::create();
        $this->notification($member->id, 'Page event');

        $body = (string) $this->handleRequest('/notifications', cookies: $this->actingAs($member))->getContent();

        self::assertStringContainsString('site-shell', $body);
        self::assertStringContainsString('Page event', $body);
        self::assertStringContainsString('href="/notifications/settings"', $body);
    }

    public function testClearingWithoutTheAnswerOfTheDialogKeepsTheEvents(): void
    {
        $member = FunctionalUserFactory::create();
        $id = $this->notification($member->id, 'Kept event');

        $response = $this->postForm('/notifications/clear', [], $member);

        self::assertNotSame(302, $response->getStatusCode());
        self::assertNotNull(Notification::query()->withoutGlobalScopes()->find($id));
    }

    public function testClearingRemovesOnlyOwnEventsAndRefreshesThePanel(): void
    {
        $member = FunctionalUserFactory::create();
        $ownId = $this->notification($member->id, 'Event to remove');
        $otherId = $this->notification(FunctionalUserFactory::create()->id, 'Other event');
        $cookies = $this->actingAs($member);

        $response = $this->handleRequest(
            uri: '/notifications/clear',
            method: 'POST',
            parameters: $this->withCsrfToken(['confirmed' => '1']),
            server: self::XHR,
            cookies: $cookies,
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/notifications/', $response->headers->get('Location'));
        self::assertNull(Notification::query()->withoutGlobalScopes()->find($ownId));
        self::assertNotNull(Notification::query()->withoutGlobalScopes()->find($otherId));

        // Fetch follows the redirect with the same header.
        $body = (string) $this->handleRequest('/notifications/', server: self::XHR, cookies: $cookies)->getContent();
        self::assertStringContainsString(d__('notifications', 'Notifications are cleared!'), $body);
        self::assertStringContainsString(d__('notifications', 'No personal notifications.'), $body);
        self::assertStringNotContainsString('data-site-notifications-clear', $body);
    }

    private function notification(int $userId, string $message): int
    {
        return Fixture::insert('notifications', [
            'user_id'    => $userId,
            'created_at' => '2026-10-31 10:00:00',
            'module'     => 'karma',
            'event_type' => 'new_vote',
            'fields'     => json_encode([
                'user_name'   => 'Sender',
                'karma_url'   => '/profile/1/karma',
                'vote_points' => '1',
                'message'     => $message,
            ], JSON_THROW_ON_ERROR),
        ]);
    }
}
