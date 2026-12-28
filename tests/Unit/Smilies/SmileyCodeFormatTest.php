<?php

declare(strict_types=1);

namespace Tests\Unit\Smilies;

use Johncms\Smilies\SmileyCodeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SmileyCodeFormatTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function codes(): iterable
    {
        yield 'a name' => [':kot:', true];
        yield 'a Cyrillic name' => [':кот-2:', true];
        yield 'a sign' => [':-)', true];
        yield 'a letter' => [':D', true];
        yield 'an empty name' => ['::', false];
        yield 'no colon' => ['kot', false];
        yield 'a space inside' => [':my cat:', false];
        // What an address, a time or an entity of the finished text would be broken by.
        yield 'a slash' => ['://', false];
        yield 'a digit' => [':30', false];
        yield 'a quote' => [':"', false];
        yield 'a tag' => [':<b', false];
        yield 'an entity' => [':&', false];
        yield 'too long' => [':' . str_repeat('a', 60) . ':', false];
    }

    #[DataProvider('codes')]
    public function testANewCodeIsChecked(string $code, bool $valid): void
    {
        self::assertSame($valid, SmileyCodeFormat::isValid($code));
    }

    public function testABareNameIsPutBetweenTheColons(): void
    {
        self::assertSame(':kot:', SmileyCodeFormat::normalize(' kot '));
        self::assertSame(':D', SmileyCodeFormat::normalize(':D'));
        self::assertSame('', SmileyCodeFormat::normalize('  '));
    }

    public function testTheCodeIsMadeOfTheNameOfTheFile(): void
    {
        self::assertSame(':big_cat:', SmileyCodeFormat::fromFileName('Big cat.gif'));
        self::assertSame(':kot:', SmileyCodeFormat::fromFileName('Кот.png'));
        self::assertSame(':smiley:', SmileyCodeFormat::fromFileName('!!!.gif'));
        self::assertTrue(SmileyCodeFormat::isValid(SmileyCodeFormat::fromFileName(str_repeat('щ', 200) . '.gif')));
    }

    public function testATakenCodeGetsTheFirstFreeNumber(): void
    {
        $taken = [':kot:', ':kot2:'];

        self::assertSame(':kot3:', SmileyCodeFormat::firstFree(':kot:', static fn (string $code): bool => in_array($code, $taken, true)));
        self::assertSame(':pes:', SmileyCodeFormat::firstFree(':pes:', static fn (string $code): bool => in_array($code, $taken, true)));
    }

    public function testTheSetOfAMemberKeepsNamesWithoutTheColonsAndSignsWhole(): void
    {
        foreach ([':kot:' => 'kot', ':D' => ':D', ':)' => ':)'] as $code => $key) {
            self::assertSame($key, SmileyCodeFormat::toKey($code));
            self::assertSame($code, SmileyCodeFormat::fromKey($key));
        }
    }
}
