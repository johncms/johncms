<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Users\Ban;
use Johncms\Users\Karma;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class ConfirmationTest extends FunctionalTestCase
{
    #[DataProvider('destructiveActions')]
    public function testAProfileActionWithoutConfirmationIsRejected(string $suffix): void
    {
        $target = FunctionalUserFactory::create();
        $moderator = FunctionalUserFactory::createSupervisor();
        $vote = Fixture::insert('karma_users', ['karma_user' => $target->id, 'points' => 1]);
        $ban = Fixture::insert('cms_ban_users', ['user_id' => $target->id, 'ban_time' => time() + 3600]);
        $url = '/profile/' . $target->id . strtr($suffix, ['{vote}' => (string) $vote, '{ban}' => (string) $ban]);

        $this->withConfig(['johncms' => ['karma' => ['on' => 1]]], function () use ($url, $moderator, $vote, $ban): void {
            self::assertSame(409, $this->postForm($url, [], $moderator)->getStatusCode());
            self::assertTrue(Karma::query()->whereKey($vote)->exists());
            self::assertGreaterThan(time(), Ban::query()->findOrFail($ban)->ban_time);
        });
    }

    public static function destructiveActions(): iterable
    {
        yield 'delete vote' => ['/karma/delete/{vote}'];
        yield 'clear karma' => ['/karma/clean'];
        yield 'finish ban' => ['/bans/{ban}/cancel'];
        yield 'delete ban' => ['/bans/{ban}/delete'];
        yield 'clear bans' => ['/bans/clear'];
        yield 'remove avatar' => ['/edit/delete-avatar'];
        yield 'remove photo' => ['/edit/delete-photo'];
    }
}
