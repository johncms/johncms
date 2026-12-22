<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Forum\Application\Console\ConvertProfileLinksCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * The addresses of the profiles before 10.0: they redirect, and the posts can be rewritten without them.
 */
final class LegacyProfileUrlTest extends FunctionalTestCase
{
    #[DataProvider('addresses')]
    public function testAnOldAddressRedirectsAGuestToTheCurrentOne(string $old, string $current): void
    {
        $response = $this->handleRequest($old);

        self::assertSame(301, $response->getStatusCode());
        self::assertSame($current, $response->headers->get('Location'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function addresses(): iterable
    {
        yield 'profile' => ['/profile/?user=5', '/profile/5/'];
        yield 'index.php' => ['/profile/index.php?act=karma&user=5&type=1', '/profile/5/karma'];
        yield 'the oldest' => ['/users/profile.php?user=5', '/profile/5/'];
        yield 'bans' => ['/users/profile.php?act=ban&user=5', '/profile/5/bans'];
        yield 'topics' => ['/profile/?act=activity&mod=topic&user=5', '/profile/5/activity/topics'];
        yield 'a page that is gone' => ['/profile/?act=friends&user=5', '/profile/5/'];
    }

    public function testAnAddressWithoutAnAccountIsNotFound(): void
    {
        foreach (['/profile/', '/profile/?user=abc', '/profile/?user[]=5', '/users/profile.php?user=0'] as $uri) {
            self::assertSame(404, $this->handleRequest($uri)->getStatusCode(), $uri);
        }
    }

    public function testTheLinksOfThePostsAreRewritten(): void
    {
        $cases = [
            '<p><a href="https://site.test/profile/?user=5">Frodo</a>, <a class="x" href=\'/users/profile.php?act=karma&amp;user=6\'>karma</a></p>'
                => '<p><a href="/profile/5/">Frodo</a>, <a class="x" href=\'/profile/6/karma\'>karma</a></p>',
            '<a href="http://www.SITE.test/users/profile.php?user=5" rel="nofollow">x</a>' => '<a href="/profile/5/" rel="nofollow">x</a>',
            '<a href="//old-name.test/profile/?user=5#top">x</a>'                          => '<a href="/profile/5/">x</a>',
            '<a href="https://other.test/profile/?user=5">x</a>'                           => null,
            '<a href="https://site.test.other.test/profile/?user=5">x</a>'                 => null,
            '<a href="/profile/?user=5-th">x</a>'                                          => null,
            '<a href="/forum/?act=search&amp;user=5">x</a>'                                => null,
            '<pre>&lt;a href="/profile/?user=5"&gt; https://site.test/profile/?user=5</pre>' => null,
        ];
        $ids = [];
        foreach (array_keys($cases) as $text) {
            $ids[$text] = Fixture::insert('forum_messages', ['text' => $text, 'deleted' => 1]);
        }
        $texts = static fn (): array => array_map(static fn (int $id): string => Capsule::table('forum_messages')->where('id', $id)->value('text'), $ids);

        self::assertStringContainsString('Links to rewrite: 4, in 3 post(s).', $this->convert(['--dry-run' => true]));
        self::assertSame(array_combine(array_keys($cases), array_keys($cases)), $texts());

        self::assertStringContainsString('Rewritten links: 4, in 3 post(s).', $this->convert());
        self::assertSame(array_combine(array_keys($cases), array_map(static fn (string $before, ?string $after): string => $after ?? $before, array_keys($cases), $cases)), $texts());
        self::assertStringContainsString('Rewritten links: 0, in 0 post(s).', $this->convert());
    }

    /** @param array<string, bool> $options */
    private function convert(array $options = []): string
    {
        return $this->withConfig(['johncms' => ['homeurl' => 'https://site.test']], static function () use ($options): string {
            $tester = new CommandTester(di(ConvertProfileLinksCommand::class));
            self::assertSame(0, $tester->execute($options + ['--host' => ['old-name.test']]));

            return $tester->getDisplay();
        });
    }
}
