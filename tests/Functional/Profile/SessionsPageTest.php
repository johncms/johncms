<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Auth\Session\AuthSessionManager;
use Johncms\Security\ClientInfoDTO;
use Johncms\Utils\UserAgentParser;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * "My devices": the device the page is open in apart from the others, each named by its browser
 * and system, and never an administrator browsing as the user.
 */
final class SessionsPageTest extends FunctionalTestCase
{
    private const string IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

    public function testTheOtherDevicesAreNamedByTheirBrowserAndHowTheyWereOpened(): void
    {
        $member = FunctionalUserFactory::create();
        $this->sessions()->start(userId: $member->id, remember: true, client: new ClientInfoDTO('198.51.100.4', '', self::IPHONE), authProvider: 'github');

        $body = $this->page($member->id);

        self::assertStringContainsString(d__('profile', 'This device'), $body);
        self::assertStringContainsString(UserAgentParser::summarize(self::IPHONE), $body);
        self::assertStringContainsString('#smartphone', $body, 'A phone is shown as one.');
        self::assertStringContainsString('198.51.100.4', $body);
        self::assertStringContainsString(sprintf(d__('profile', 'Signed in through %s'), 'GitHub'), $body);
        self::assertStringContainsString(d__('profile', 'Signed in with a password'), $body, 'The device the page is open in.');
        // The whole User-Agent stays at hand for whoever does not recognise the summary.
        self::assertStringContainsString(self::IPHONE, $body);
    }

    public function testWithNoOtherDevicesThePageSaysSo(): void
    {
        $member = FunctionalUserFactory::create();

        $body = $this->page($member->id);

        self::assertStringContainsString(d__('profile', 'No other devices'), $body);
        self::assertStringNotContainsString(d__('profile', 'Sign out on all other devices'), $body);
    }

    public function testAnAdministratorBrowsingAsTheUserIsNotListed(): void
    {
        $member = FunctionalUserFactory::create();
        $this->sessions()->start(
            userId: $member->id,
            remember: false,
            client: new ClientInfoDTO('203.0.113.99', '', self::IPHONE),
            impersonatorId: FunctionalUserFactory::createSupervisor()->id,
        );

        self::assertStringNotContainsString('203.0.113.99', $this->page($member->id));
    }

    private function page(int $userId): string
    {
        $response = $this->handleRequest('/profile/sessions', cookies: $this->actingAs($userId));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return (string) $response->getContent();
    }

    private function sessions(): AuthSessionManager
    {
        return $this->container()->get(AuthSessionManager::class);
    }
}
