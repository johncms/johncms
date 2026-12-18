<?php

declare(strict_types=1);

namespace Tests\Functional\Admin;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Events\AuthEvent;
use Johncms\Auth\Events\AuthEventType;
use Johncms\Auth\Session\AuthSessionManager;
use Johncms\Security\ClientInfoDTO;
use Johncms\Users\User;
use Johncms\Utils\UserAgentParser;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The devices of an account in the panel: seen and signed out by whoever may edit the account,
 * where they are only by whoever may see where accounts come from, and an administrator browsing
 * as the user only by whoever may do the same.
 */
final class UserSessionsTest extends FunctionalTestCase
{
    private const string CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    public function testTheStaffSeeHowAndFromWhereTheAccountIsSignedIn(): void
    {
        $member = FunctionalUserFactory::create();
        $this->sessions()->start(userId: $member->id, remember: true, client: new ClientInfoDTO('203.0.113.7', '', self::CHROME), authProvider: 'github');

        $body = $this->pageOf($member, FunctionalUserFactory::createSupervisor());

        self::assertStringContainsString(UserAgentParser::summarize(self::CHROME), $body);
        self::assertMatchesRegularExpression('~<td>\s*GitHub\s*</td>~', $body);
        self::assertStringContainsString('203.0.113.7', $body);
    }

    public function testWhereTheDevicesAreIsForWhoeverMaySeeWhereAccountsComeFrom(): void
    {
        $member = FunctionalUserFactory::create();
        $this->sessions()->start($member->id, true, new ClientInfoDTO('203.0.113.7', '', self::CHROME));

        $body = $this->pageOf($member, $this->editor());

        self::assertStringContainsString(UserAgentParser::summarize(self::CHROME), $body);
        self::assertStringNotContainsString('203.0.113.7', $body);
        self::assertStringNotContainsString(self::CHROME, $body);
    }

    public function testAnAdministratorBrowsingAsTheUserIsShownOnlyToWhoeverMayDoTheSame(): void
    {
        $member = FunctionalUserFactory::create();
        $admin = FunctionalUserFactory::createSupervisor(['name' => 'Gandalf']);
        $this->sessions()->start(userId: $member->id, remember: false, client: $this->client(), impersonatorId: $admin->id);
        $marker = sprintf(d__('admin', 'opened by %s'), 'Gandalf');

        self::assertStringNotContainsString($marker, $this->pageOf($member, $this->editor()));
        self::assertStringContainsString($marker, $this->pageOf($member, FunctionalUserFactory::createSupervisor()));
    }

    public function testTheDevicesOfAnAccountAboveAreNotShown(): void
    {
        $owner = FunctionalUserFactory::createSupervisor();
        $editor = $this->editor();

        $response = $this->handleRequest('/admin/users/' . $owner->id . '/sessions', cookies: $this->actingAs($editor));
        $card = (string) $this->handleRequest('/admin/users/' . $owner->id, cookies: $this->actingAs($editor))->getContent();

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringNotContainsString('/admin/users/' . $owner->id . '/sessions', $card);
    }

    public function testASessionIsClosedAndTheLogSaysWhoClosedIt(): void
    {
        $member = FunctionalUserFactory::create();
        $phone = $this->sessions()->start($member->id, true, $this->client());
        $laptop = $this->sessions()->start($member->id, true, $this->client());
        $editor = $this->editor();

        $response = $this->postForm('/admin/users/' . $member->id . '/sessions/' . $phone->session->id . '/revoke', [], $editor);

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame([$laptop->session->id], $this->activeIds($member));
        $entry = AuthEvent::query()->where('event', '=', AuthEventType::SessionRevoked->value)->where('user_id', '=', $member->id)->firstOrFail();
        self::assertSame($editor->id, $entry->actor_id);
    }

    public function testASessionOfAnotherAccountIsNotClosedThroughThisOne(): void
    {
        $member = FunctionalUserFactory::create();
        $stranger = FunctionalUserFactory::create();
        $theirs = $this->sessions()->start($stranger->id, true, $this->client());

        $this->postForm('/admin/users/' . $member->id . '/sessions/' . $theirs->session->id . '/revoke', [], $this->editor());

        self::assertSame([$theirs->session->id], $this->activeIds($stranger));
    }

    public function testEverySessionOfTheAccountIsClosed(): void
    {
        $member = FunctionalUserFactory::create();
        $this->sessions()->start($member->id, true, $this->client());
        $this->sessions()->start(userId: $member->id, remember: false, client: $this->client(), impersonatorId: FunctionalUserFactory::createSupervisor()->id);

        $this->postForm('/admin/users/' . $member->id . '/sessions/revoke-all', [], $this->editor());

        self::assertSame([], $this->activeIds($member));
    }

    /**
     * On their own account the staff close the other devices and stay signed in here, as with a
     * new password.
     */
    public function testTheOwnerStaysSignedInOnTheDeviceThePageIsOpenIn(): void
    {
        $owner = FunctionalUserFactory::createSupervisor();
        $elsewhere = $this->sessions()->start($owner->id, true, $this->client());
        $cookies = $this->actingAs($owner);

        $this->handleRequest('/admin/users/' . $owner->id . '/sessions/revoke-all', 'POST', $this->withCsrfToken([]), cookies: $cookies);

        $active = $this->activeIds($owner);
        self::assertCount(1, $active);
        self::assertNotContains($elsewhere->session->id, $active);
    }

    private function pageOf(User $user, User $visitor): string
    {
        $response = $this->handleRequest('/admin/users/' . $user->id . '/sessions', cookies: $this->actingAs($visitor));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return (string) $response->getContent();
    }

    /**
     * May edit profiles, and nothing more: neither where accounts come from nor browsing as them.
     */
    private function editor(): User
    {
        return FunctionalUserFactory::createWithPermissions(
            [CorePermissions::ADMIN_ACCESS, CorePermissions::USERS_VIEW, CorePermissions::USERS_PROFILE_EDIT],
            level: 20
        );
    }

    /**
     * @return list<int>
     */
    private function activeIds(User $user): array
    {
        return array_values($this->sessions()->allActiveFor($user->id)->pluck('id')->all());
    }

    private function sessions(): AuthSessionManager
    {
        return $this->container()->get(AuthSessionManager::class);
    }

    private function client(): ClientInfoDTO
    {
        return new ClientInfoDTO('127.0.0.1', '', 'phpunit');
    }
}
