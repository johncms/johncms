<?php

declare(strict_types=1);

namespace Tests\Functional\Online;

use Johncms\Modules\Online\Domain\Repository\OnlineGuestRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Where a visitor is, as "who is online" says it: a place inside the forum by the name of the
 * topic, any other place by the dictionary of places.
 *
 * The assertions name data rather than words: the site answers in its own language, and what is
 * pinned here is which page a visitor is said to be on.
 */
final class VisitorPlacesTest extends FunctionalTestCase
{
    private const string TOPIC = 'An argument about tabs';

    private ?string $topicUrl = null;

    public function testAMemberInATopicOfTheForumIsShownThereByTheNameOfTheTopic(): void
    {
        FunctionalUserFactory::create(['lastdate' => time(), 'place' => $this->topicUrl()]);

        $page = (string) $this->handleRequest('/online')->getContent();

        self::assertStringContainsString(self::TOPIC, $page);
        self::assertStringContainsString('href="' . $this->topicUrl() . '"', $page);
    }

    public function testAMemberElsewhereIsShownByTheDictionaryOfPlaces(): void
    {
        FunctionalUserFactory::create(['lastdate' => time(), 'place' => '/news']);

        self::assertMatchesRegularExpression(
            '~<a href="[^"]*/news/">~',
            (string) $this->handleRequest('/online')->getContent()
        );
    }

    public function testTheHistoryShowsTheTopicAMemberWasLastIn(): void
    {
        FunctionalUserFactory::create(['lastdate' => time() - 3600, 'place' => $this->topicUrl()]);

        self::assertStringContainsString(self::TOPIC, (string) $this->handleRequest('/online/history')->getContent());
    }

    public function testHistoryShowsTheLastVisitRatherThanTheStartOfTheSession(): void
    {
        $lastVisit = time() - 3600;
        $sessionStart = $lastVisit - 7200;
        FunctionalUserFactory::create(['lastdate' => $lastVisit, 'sestime' => $sessionStart]);

        $page = (string) $this->handleRequest('/online/history')->getContent();
        $dates = $this->container()->get(DateFormatterInterface::class);

        self::assertStringContainsString($dates->format($lastVisit), $page);
        self::assertStringNotContainsString($dates->format($sessionStart), $page);
    }

    public function testTheStaffSeeTheTopicAGuestIsIn(): void
    {
        Fixture::insert('cms_sessions', [
            'session_id' => str_repeat('a', 32),
            'lastdate'   => time(),
            'sestime'    => time(),
            'place'      => $this->topicUrl(),
        ]);

        $page = $this->handleRequest('/online/guest', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));

        self::assertStringContainsString(self::TOPIC, (string) $page->getContent());
    }

    public function testActiveGuestUserAgentsAreCountedExactlyPerIp(): void
    {
        $ip = '203.0.113.42';
        $otherIp = '203.0.113.43';
        $now = time();
        foreach ([
            [$ip, 'Firefox/120.0', $now, 0],
            [$ip, 'Firefox/120.0', $now, 1],
            [$ip, 'firefox/120.0', $now, 0],
            [$ip, 'Firefox/119.0', $now - 301, 0],
            [$ip, '', $now, 0],
            [$otherIp, 'Chrome/120.0', $now, 0],
        ] as $index => [$address, $agent, $lastActivity, $proxy]) {
            Fixture::insert('cms_sessions', [
                'session_id'   => str_pad((string) $index, 32, '0', STR_PAD_LEFT),
                'ip'           => ip2long($address),
                'ip_via_proxy' => $proxy,
                'browser'      => $agent,
                'lastdate'     => $lastActivity,
                'sestime'      => $lastActivity,
                'place'        => '/news',
            ]);
        }

        $repository = $this->container()->get(OnlineGuestRepositoryInterface::class);

        self::assertSame([$ip => 2], $repository->countUserAgentsByIp([$ip]));

        $response = $this->handleRequest('/online/guest?setlng=ru', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));
        $page = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Разных UA гостей за 5 мин: 2', $page);
        self::assertStringNotContainsString('Разных UA гостей за 5 мин: 1', $page);
        self::assertMatchesRegularExpression('/Активность [0-9]+ с назад/u', $page);
    }

    /**
     * A topic in a section of the forum, created on first use, and the address of it.
     */
    private function topicUrl(): string
    {
        if ($this->topicUrl !== null) {
            return $this->topicUrl;
        }

        $sectionId = Fixture::insert('forum_sections', [
            'name'         => 'Editors',
            'slug'         => 'editors',
            'parent'       => 0,
            'section_type' => 1,
        ]);
        $topicId = Fixture::insert('forum_topic', [
            'section_id' => $sectionId,
            'name'       => self::TOPIC,
            'slug'       => 'tabs',
        ]);

        return $this->topicUrl = '/forum/editors/tabs-' . $topicId . '/';
    }
}
