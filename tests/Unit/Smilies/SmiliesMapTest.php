<?php

declare(strict_types=1);

namespace Tests\Unit\Smilies;

use Johncms\Smilies\SmiliesRenderer;
use Tests\Support\SmileySetFactory;

final class SmiliesMapTest extends SmiliesTestCase
{
    public function testEveryCodeDrawsThePictureTheHiddenOnesIncluded(): void
    {
        $map = $this->map()->get();

        self::assertSame(
            [
                ':D'         => '/upload/d.gif',
                ':kot:'      => '/upload/kot.gif',
                ':cat:'      => '/upload/kot.gif',
                ':old:'      => '/upload/old.gif',
                ':retired:'  => '/upload/retired.gif',
                ':кот:'      => '/upload/kot.gif',
                ':цат:'      => '/upload/kot.gif',
                ':олд:'      => '/upload/old.gif',
                ':ретиред:'  => '/upload/retired.gif',
            ],
            $map['usr'],
        );
        self::assertSame([':ban:' => '/upload/ban.png', ':бан:' => '/upload/ban.png'], $map['adm']);
    }

    public function testACodeThatWasGivenWinsOverTheCyrillicSpellingOfAnother(): void
    {
        $map = $this->map([SmileySetFactory::make(1, 'Animals', [['own.gif', [':кот:']], ['kot.gif', [':kot:']]])]);

        self::assertSame('/upload/own.gif', $map->get()['usr'][':кот:']);
    }

    public function testOnlyWhatIsVisibleIsOffered(): void
    {
        $sets = $this->map()->sets(withAdminSmilies: false);

        self::assertSame([1, 2], array_column($sets, 'id'));
        self::assertSame([['code' => ':kot:', 'path' => 'kot.gif', 'still' => null, 'aliases' => [':кот:', ':cat:']]], $sets[1]['smilies']);
        self::assertSame([1, 2, 5], array_column($this->map()->sets(withAdminSmilies: true), 'id'));
    }

    public function testATakenCodeIsKnownWhateverTheSpelling(): void
    {
        $map = $this->map();

        self::assertTrue($map->isTaken(':кот:'));
        self::assertTrue($map->isTaken(':ban:'));
        self::assertFalse($map->isTaken(':cat:', 'kot.gif'));
        self::assertFalse($map->isTaken(':free:'));
        self::assertFalse($map->isTaken(':d'), ':D is another code.');
    }

    public function testTheMapIsKeptUntilItIsRefreshed(): void
    {
        $this->map()->get();
        $changed = $this->map([]);

        self::assertArrayHasKey(':kot:', $changed->get()['usr']);

        $changed->refresh();

        self::assertSame(['usr' => [], 'adm' => []], $changed->get());
    }

    public function testTheRendererAddsTheAddressOfTheSite(): void
    {
        $html = (new SmiliesRenderer($this->map()))->render('hi :kot: :ban:');

        self::assertSame('hi <img class="smiley" src="' . rtrim((string) (config('johncms')['homeurl'] ?? ''), '/') . '/upload/kot.gif" alt="" /> :ban:', $html);
    }
}
