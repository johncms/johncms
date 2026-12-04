<?php

declare(strict_types=1);

namespace Tests\Functional\Mentions;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Mentions\MentionNotifier;
use Johncms\Mentions\MentionPlace;
use Johncms\Notifications\Notification;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * What a member and the site set about mentions: the suggestions of the editor, the choice not to
 * be mentioned, and the limits in the panel.
 */
final class MentionSettingsTest extends FunctionalTestCase
{
    public function testTheEditorSuggestsConfirmedMembersByTheStartOfTheLogin(): void
    {
        $writer = $this->member('writer');
        $this->member('anna');
        $this->member('annabel');
        $this->member('anton', ['preg' => 0]);
        $this->member('bob');

        $users = $this->suggestions('An', $writer);

        self::assertSame(['anna', 'annabel'], array_column($users, 'login'));
        self::assertSame('Anna', $users[0]['name']);
    }

    public function testAShortQueryAndTheWriterThemselfAreNotSuggested(): void
    {
        $writer = $this->member('writer');

        self::assertSame([], $this->suggestions('w', $writer));
        self::assertSame([], $this->suggestions('wri', $writer));
    }

    public function testAMemberWhoTurnedMentionsOffIsNeitherSuggestedNorNotified(): void
    {
        $writer = $this->member('writer');
        $quiet = $this->member('quiet');

        $this->postForm('/profile/settings', ['timeshift' => 0, 'kmess' => 10, 'fieldHeight' => 3], $quiet);
        self::assertSame(0, (int) User::query()->findOrFail($quiet->id)->set_user->mentions);

        self::assertSame([], $this->suggestions('qu', $writer));

        $this->handleRequest('/', cookies: $this->actingAs($writer));
        $this->container()->get(MentionNotifier::class)->notify(
            new MentionPlace(event: 'comment', entityId: 1, title: 'A place', url: '/', thread: 'test', visibleTo: static fn (): bool => true),
            '<p>@quiet hello</p>',
        );
        self::assertSame(0, Notification::query()->withoutGlobalScope('access')->where('module', MentionNotifier::MODULE)->count());
    }

    public function testTheSettingsPageKeepsMentionsOnByDefault(): void
    {
        $member = $this->member('member');

        $page = (string) $this->handleRequest('/profile/settings', cookies: $this->actingAs($member))->getContent();

        self::assertMatchesRegularExpression('/name="mentions" value="1" id="mentions" checked/', $page);
        self::assertStringContainsString('@member', $page);
    }

    public function testASuggestionNeedsAnAccount(): void
    {
        $response = $this->handleRequest('/profile/mentions?q=an');

        self::assertNotSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testThePanelShowsTheLimitsToThoseWhoManageTheSite(): void
    {
        $content = $this->withConfig(
            ['johncms' => ['mentions' => ['max_per_text' => 7, 'per_hour' => 0, 'min_account_age_hours' => 48]]],
            fn (): string => (string) $this->handleRequest('/admin/settings/mentions', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent(),
        );

        self::assertStringContainsString('name="max_per_text" id="mentions-max_per_text" value="7"', $content);
        self::assertStringContainsString('name="per_hour" id="mentions-per_hour" value="0"', $content);
        self::assertStringContainsString('name="min_account_age_hours" id="mentions-min_account_age_hours" value="48"', $content);

        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS], level: 60);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest('/admin/settings/mentions', cookies: $this->actingAs($moderator))->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->postForm('/admin/settings/mentions', ['per_hour' => 1], $moderator)->getStatusCode());
    }

    /** @return list<array{login: string, name: string, avatar: string}> */
    private function suggestions(string $query, User $visitor): array
    {
        $response = $this->handleRequest('/profile/mentions?q=' . $query, cookies: $this->actingAs($visitor));
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR)['users'];
    }

    /** @param array<string, mixed> $attributes */
    private function member(string $login, array $attributes = []): User
    {
        $user = FunctionalUserFactory::create($attributes + ['name' => ucfirst($login), 'name_lat' => $login, 'datereg' => time() - 2 * 86400]);
        Capsule::table('users')->where('id', $user->id)->update(['lastdate' => time()]);

        return $user;
    }
}
