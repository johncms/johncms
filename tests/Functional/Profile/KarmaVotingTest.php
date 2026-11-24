<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Users\Karma;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class KarmaVotingTest extends FunctionalTestCase
{
    private const array SETTINGS = ['johncms' => ['karma' => ['on' => 1, 'forum' => 0, 'karma_points' => 5]]];

    public function testAnAccountCannotVoteForItself(): void
    {
        $voter = FunctionalUserFactory::create(['datereg' => time() - 8 * 86400]);
        $profile = '/profile/' . $voter->id;
        $voteUrl = $profile . '/karma/vote';
        $cookies = $this->actingAs($voter);

        $this->withConfig(self::SETTINGS, function () use ($profile, $voteUrl, $cookies, $voter): void {
            $page = $this->handleRequest($profile, cookies: $cookies);
            self::assertStringNotContainsString('href="' . $voteUrl . '"', (string) $page->getContent());

            $form = $this->handleRequest($voteUrl, cookies: $cookies);
            self::assertStringContainsString(d__('profile', 'You are not allowed to vote for users'), (string) $form->getContent());
            $result = $this->postForm($voteUrl, ['type' => 1, 'points' => 1], $voter);
            self::assertStringContainsString(d__('profile', 'You are not allowed to vote for users'), (string) $result->getContent());
            self::assertFalse(Karma::query()->exists());
        });
    }

    public function testRegistrationAgeAppliesToTheProfileButtonAndTheForm(): void
    {
        $voter = FunctionalUserFactory::create(['datereg' => time() - 6 * 86400, 'ip' => ip2long('192.0.2.1')]);
        $target = FunctionalUserFactory::create(['ip' => ip2long('192.0.2.2')]);
        $profile = '/profile/' . $target->id;
        $voteUrl = $profile . '/karma/vote';
        $cookies = $this->actingAs($voter);

        $this->withConfig(self::SETTINGS, function () use ($profile, $voteUrl, $cookies): void {
            $page = $this->handleRequest($profile, cookies: $cookies);
            self::assertSame(200, $page->getStatusCode());
            self::assertStringNotContainsString('href="' . $voteUrl . '"', (string) $page->getContent());

            $form = $this->handleRequest($voteUrl, cookies: $cookies);
            $message = sprintf(
                d__('profile', 'Users can take part in voting if they have stayed on a site not less %s and their score on the forum %d posts.'),
                '7 ' . d__('profile', 'days'),
                0,
            );
            self::assertStringContainsString($message, (string) $form->getContent());
        });
    }

    public function testVotesAreLimitedPerTargetAndShareTheAvailablePoints(): void
    {
        $voter = FunctionalUserFactory::create(['datereg' => time() - 8 * 86400, 'ip' => ip2long('192.0.2.21')]);
        $first = FunctionalUserFactory::create(['ip' => ip2long('192.0.2.22')]);
        $second = FunctionalUserFactory::create(['ip' => ip2long('192.0.2.23')]);
        $third = FunctionalUserFactory::create(['ip' => ip2long('192.0.2.24')]);

        $this->withConfig(self::SETTINGS, function () use ($voter, $first, $second, $third): void {
            $firstUrl = '/profile/' . $first->id . '/karma/vote';
            $secondUrl = '/profile/' . $second->id . '/karma/vote';
            $thirdUrl = '/profile/' . $third->id . '/karma/vote';
            self::assertSame(302, $this->postForm($firstUrl, ['type' => 1, 'points' => 2], $voter)->getStatusCode());
            self::assertSame(200, $this->postForm($firstUrl, ['type' => 1, 'points' => 1], $voter)->getStatusCode());
            self::assertSame(302, $this->postForm($secondUrl, ['type' => 1, 'points' => 3], $voter)->getStatusCode());
            self::assertSame(200, $this->postForm($thirdUrl, ['type' => 1, 'points' => 1], $voter)->getStatusCode());
            self::assertSame(2, Karma::query()->count());
            self::assertSame(5, (int) Karma::query()->sum('points'));
        });
    }
}
