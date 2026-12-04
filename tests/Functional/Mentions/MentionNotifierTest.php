<?php

declare(strict_types=1);

namespace Tests\Functional\Mentions;

use Johncms\Auth\CurrentUser;
use Johncms\Auth\Identity;
use Johncms\Mentions\Exceptions\MentionLimitException;
use Johncms\Mentions\MentionGuard;
use Johncms\Mentions\MentionNotifier;
use Johncms\Mentions\MentionPlace;
use Johncms\Notifications\Notification;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class MentionNotifierTest extends FunctionalTestCase
{
    private const int DAY = 86400;

    public function testTheMentionedMemberIsToldAndTheAuthorIsNot(): void
    {
        $author = $this->signIn($this->member('author'));
        $mentioned = $this->member('mentioned');

        $this->notifier()->notify($this->place(), '<p>@mentioned @author look</p>');

        self::assertSame([$mentioned->id], $this->toldAbout(1));
        self::assertSame($author->name, $this->notificationOf($mentioned)->fields['user_name']);
    }

    public function testAMemberWhoIgnoresTheAuthorIsNotTold(): void
    {
        $author = $this->signIn($this->member('author'));
        $ignoring = $this->member('ignoring');
        Fixture::insert('cms_contact', ['user_id' => $ignoring->id, 'from_id' => $author->id, 'ban' => 1]);

        $this->notifier()->notify($this->place(), '<p>@ignoring</p>');

        self::assertSame([], $this->toldAbout(1));
    }

    /** A place closed to somebody does not reach them through a notification. */
    public function testAMemberWhoCannotReadThePlaceIsNotTold(): void
    {
        $this->signIn($this->member('author'));
        $outsider = $this->member('outsider');

        $this->notifier()->notify(
            $this->place(visibleTo: static fn (Identity $identity): bool => $identity->userId !== $outsider->id),
            '<p>@outsider</p>',
        );

        self::assertSame([], $this->toldAbout(1));
    }

    public function testAnAnswerAlreadySentIsNotRepeated(): void
    {
        $this->signIn($this->member('author'));
        $answered = $this->member('answered');

        $this->notifier()->notify($this->place(), '<p>@answered</p>', alreadyTold: [$answered->id]);

        self::assertSame([], $this->toldAbout(1));
    }

    public function testAnEditTellsOnlyThePeopleItAdds(): void
    {
        $this->signIn($this->member('author'));
        $this->member('first');
        $second = $this->member('second');

        $this->notifier()->notify($this->place(), '<p>@first @second</p>', previousHtml: '<p>@first</p>');

        self::assertSame([$second->id], $this->toldAbout(1));
    }

    /** One unread mention per discussion: the next ones of the same topic wait behind it. */
    public function testAnUnreadMentionOfTheSameThreadIsNotDoubled(): void
    {
        $this->signIn($this->member('author'));
        $mentioned = $this->member('mentioned');

        $this->notifier()->notify($this->place(entityId: 1), '<p>@mentioned</p>');
        $this->notifier()->notify($this->place(entityId: 2), '<p>@mentioned again</p>');
        $this->notifier()->notify($this->place(entityId: 3, thread: 'test:other'), '<p>@mentioned elsewhere</p>');

        self::assertSame([$mentioned->id], $this->toldAbout(1));
        self::assertSame([], $this->toldAbout(2));
        self::assertSame([$mentioned->id], $this->toldAbout(3));
    }

    public function testAFreshAccountTellsNobodyUnlessTheLimitIsOff(): void
    {
        $this->signIn($this->member('author', registeredAgo: 3600));
        $mentioned = $this->member('mentioned');

        $this->notifier()->notify($this->place(entityId: 1), '<p>@mentioned</p>');
        self::assertSame([], $this->toldAbout(1));

        $this->withConfig(['johncms' => ['mentions' => ['min_account_age_hours' => 0]]], function (): void {
            $this->notifier()->notify($this->place(entityId: 2), '<p>@mentioned</p>');
        });
        self::assertSame([$mentioned->id], $this->toldAbout(2));
    }

    public function testTheHourlyLimitStopsTheNotificationsButNotTheText(): void
    {
        $this->signIn($this->member('author'));
        $first = $this->member('first');
        $this->member('second');

        $this->withConfig(['johncms' => ['mentions' => ['per_hour' => 1]]], function (): void {
            $this->notifier()->notify($this->place(entityId: 1, thread: 'test:a'), '<p>@first</p>');
            $this->notifier()->notify($this->place(entityId: 2, thread: 'test:b'), '<p>@second</p>');
        });

        self::assertSame([$first->id], $this->toldAbout(1));
        self::assertSame([], $this->toldAbout(2));
    }

    public function testDeletingTheTextTakesTheNotificationsBack(): void
    {
        $this->signIn($this->member('author'));
        $this->member('mentioned');
        $this->notifier()->notify($this->place(), '<p>@mentioned</p>');

        $this->notifier()->withdrawn('test', [1]);

        self::assertSame([], $this->toldAbout(1));
    }

    public function testTheGuardRefusesTooManyMentionsUnlessTheLimitIsOff(): void
    {
        $guard = $this->container()->get(MentionGuard::class);
        $html = '<p>@aa @bb @cc</p>';

        $this->withConfig(['johncms' => ['mentions' => ['max_per_text' => 2]]], function () use ($guard, $html): void {
            $this->expectException(MentionLimitException::class);
            $guard->check($html);
        });

        $this->withConfig(['johncms' => ['mentions' => ['max_per_text' => 0]]], static function () use ($guard, $html): void {
            $guard->check($html);
        });
    }

    public function testTheLinkOfAMentionLeadsToTheProfileOfItsLogin(): void
    {
        $viewer = $this->member('viewer');
        $mentioned = $this->member('mentioned');

        $found = $this->handleRequest('/profile/@Mentioned', cookies: $this->actingAs($viewer));
        $unknown = $this->handleRequest('/profile/@nobody_holds_this', cookies: $this->actingAs($viewer));

        self::assertSame('/profile/' . $mentioned->id, $found->headers->get('Location'));
        self::assertSame(404, $unknown->getStatusCode());
    }

    private function member(string $login, int $registeredAgo = 2 * self::DAY): User
    {
        return FunctionalUserFactory::create(['name' => ucfirst($login), 'name_lat' => $login, 'datereg' => time() - $registeredAgo]);
    }

    /** @param (callable(Identity): bool)|null $visibleTo */
    private function place(int $entityId = 1, string $thread = 'test:1', ?callable $visibleTo = null): MentionPlace
    {
        return new MentionPlace(
            event: 'test',
            entityId: $entityId,
            title: 'A topic',
            url: '/test/' . $entityId,
            thread: $thread,
            visibleTo: ($visibleTo ?? static fn (Identity $identity): bool => true)(...),
        );
    }

    /** @return list<int> */
    private function toldAbout(int $entityId): array
    {
        return Notification::query()
            ->withoutGlobalScope('access')
            ->where('module', MentionNotifier::MODULE)
            ->where('entity_id', $entityId)
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    private function notificationOf(User $user): Notification
    {
        return Notification::query()->withoutGlobalScope('access')->where('user_id', $user->id)->firstOrFail();
    }

    private function notifier(): MentionNotifier
    {
        return $this->container()->get(MentionNotifier::class);
    }

    /** The visitor of what follows is the one this request was made by. */
    private function signIn(User $user): User
    {
        $this->handleRequest('/', cookies: $this->actingAs($user));
        self::assertSame($user->id, $this->container()->get(CurrentUser::class)->id());

        return $user;
    }
}
