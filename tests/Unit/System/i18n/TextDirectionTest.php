<?php

declare(strict_types=1);

namespace Tests\Unit\System\i18n;

use Johncms\System\i18n\TextDirection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextDirectionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function locales(): iterable
    {
        yield 'Arabic' => ['ar', true];
        yield 'Persian' => ['fa', true];
        yield 'Urdu' => ['ur', true];
        yield 'Russian' => ['ru', false];
        yield 'English' => ['en', false];
    }

    #[DataProvider('locales')]
    public function testTellsWhichLanguagesRunFromRightToLeft(string $locale, bool $rightToLeft): void
    {
        self::assertSame($rightToLeft, TextDirection::isRightToLeft($locale));
    }
}
