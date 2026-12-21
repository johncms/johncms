<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\Users\Birthday;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BirthdayTest extends TestCase
{
    protected function setUp(): void
    {
        // The messages of the errors are translated, and the function comes with the translator.
        TranslatorFunctions::register(new Translator());
    }

    #[DataProvider('dates')]
    public function testOnlyARealPastDateOrNothingIsTaken(int $day, int $month, int $year, bool $taken): void
    {
        self::assertSame($taken, (new Birthday($day, $month, $year))->error() === null);
    }

    /** @return iterable<string, array{int, int, int, bool}> */
    public static function dates(): iterable
    {
        yield 'nothing' => [0, 0, 0, true];
        yield 'a date' => [22, 10, 1990, true];
        yield 'the 29th of February' => [29, 2, 2000, true];
        yield 'no year' => [22, 10, 0, false];
        yield 'a day alone' => [22, 0, 0, false];
        yield 'the 31st of February' => [31, 2, 1990, false];
        yield 'the 29th of February of a common year' => [29, 2, 1990, false];
        yield 'too long ago' => [1, 1, 1899, false];
        yield 'the future' => [1, 1, 3000, false];
        yield 'a negative day' => [-1, 1, 1990, false];
    }
}
