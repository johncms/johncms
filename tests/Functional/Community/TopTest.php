<?php

declare(strict_types=1);

namespace Tests\Functional\Community;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class TopTest extends FunctionalTestCase
{
    #[DataProvider('modes')]
    public function testTopOnlyShowsApprovedAccounts(string $mode, string $counter): void
    {
        FunctionalUserFactory::create(['name' => 'RankedMember', $counter => 5]);
        FunctionalUserFactory::create(['name' => 'PendingMember', 'preg' => 0, $counter => 100]);
        FunctionalUserFactory::create(['name' => 'UnverifiedMember', 'email_confirmed' => 0, $counter => 110]);

        $this->withConfig(['johncms' => ['karma' => ['on' => 1], 'user_email_confirmation' => 1]], function () use ($mode): void {
            $response = $this->handleRequest('/community/top/' . $mode . '/');
            self::assertSame(200, $response->getStatusCode());
            $page = (string) $response->getContent();
            self::assertStringContainsString('RankedMember', $page);
            self::assertStringNotContainsString('PendingMember', $page);
            self::assertStringNotContainsString('UnverifiedMember', $page);
        });
    }

    public function testDisabledKarmaModeFallsBackToForum(): void
    {
        FunctionalUserFactory::create(['name' => 'ForumLeader', 'postforum' => 10]);
        FunctionalUserFactory::create(['name' => 'KarmaLeader', 'karma_plus' => 10]);

        $this->withConfig(['johncms' => ['karma' => ['on' => 0]]], function (): void {
            $response = $this->handleRequest('/community/top/karma/');
            self::assertSame(200, $response->getStatusCode());
            $page = (string) $response->getContent();
            self::assertStringNotContainsString('href="/community/top/karma/"', $page);
            self::assertStringContainsString('ForumLeader', $page);
            self::assertStringNotContainsString('KarmaLeader', $page);
        });
    }

    public static function modes(): iterable
    {
        yield 'forum' => ['forum', 'postforum'];
        yield 'guestbook' => ['guest', 'postguest'];
        yield 'comments' => ['comm', 'komm'];
        yield 'karma' => ['karma', 'karma_plus'];
    }
}
