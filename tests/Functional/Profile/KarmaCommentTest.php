<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Dom\HTMLDocument;
use Johncms\Users\Karma;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

final class KarmaCommentTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SmileyFixture::standard($this->container());
    }

    #[DataProvider('lists')]
    public function testSmiliesRenderAsImagesWhileTheCommentRemainsPlainText(string $suffix): void
    {
        $owner = FunctionalUserFactory::create();
        $voter = FunctionalUserFactory::create();
        $text = 'Thanks :) <b>plain</b> & "quotes" <script>alert("bad")</script>';

        Karma::query()->create([
            'user_id'    => $voter->id,
            'name'       => $voter->name,
            'karma_user' => $owner->id,
            'points'     => 1,
            'type'       => 1,
            'time'       => time(),
            'text'       => $text,
        ]);

        $response = $this->withConfig(
            ['johncms' => ['karma' => ['on' => 1]]],
            fn (): Response => $this->handleRequest('/profile/' . $owner->id . '/karma' . $suffix, cookies: $this->actingAs($owner))
        );

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        $comment = $page->querySelector('.site-profile-entry__text');
        self::assertNotNull($comment);
        self::assertCount(1, $comment->querySelectorAll('img[src*="/upload/smilies/"]'));
        self::assertCount(0, $comment->querySelectorAll('b, script'));
        self::assertStringContainsString('<b>plain</b> & "quotes" <script>alert("bad")</script>', $comment->textContent);
        self::assertStringNotContainsString('<img', $comment->textContent);
        self::assertSame($text, Karma::query()->firstOrFail()->text);
    }

    public function testRecentVotesBelongToTheProfileOwner(): void
    {
        $owner = FunctionalUserFactory::create();
        $visitor = FunctionalUserFactory::create();
        $response = $this->withConfig(
            ['johncms' => ['karma' => ['on' => 1]]],
            fn (): Response => $this->handleRequest('/profile/' . $owner->id . '/karma/new', cookies: $this->actingAs($visitor))
        );

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testRecentVotesUseTheSameTimeWindowInTheProfileAndList(): void
    {
        $owner = FunctionalUserFactory::create();
        $voter = FunctionalUserFactory::create();
        foreach ([3600 => 'A recent assessment', 172800 => 'An older assessment'] as $age => $text) {
            Karma::query()->create([
                'user_id'    => $voter->id,
                'name'       => $voter->name,
                'karma_user' => $owner->id,
                'points'     => 1,
                'type'       => 1,
                'time'       => time() - $age,
                'text'       => $text,
            ]);
        }
        $profileUrl = '/profile/' . $owner->id;
        $listUrl = $profileUrl . '/karma/new';
        $cookies = $this->actingAs($owner);

        $this->withConfig(['johncms' => ['karma' => ['on' => 1]]], function () use ($profileUrl, $listUrl, $cookies): void {
            $profile = $this->handleRequest($profileUrl, cookies: $cookies);
            $page = HTMLDocument::createFromString((string) $profile->getContent(), LIBXML_NOERROR);
            $counter = $page->querySelector('a[href="' . $listUrl . '"]');
            self::assertNotNull($counter);
            self::assertStringStartsWith('1 ', trim($counter->textContent));

            for ($i = 0; $i < 2; ++$i) {
                $list = $this->handleRequest($listUrl, cookies: $cookies);
                self::assertSame(200, $list->getStatusCode());
                self::assertStringContainsString('A recent assessment', (string) $list->getContent());
                self::assertStringNotContainsString('An older assessment', (string) $list->getContent());
            }
        });
    }

    public static function lists(): iterable
    {
        yield 'all votes' => ['?type=2'];
        yield 'new responses' => ['/new'];
    }
}
