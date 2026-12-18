<?php

declare(strict_types=1);

namespace Tests\Unit\System\i18n;

use Johncms\System\i18n\BrowserLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrowserLanguageTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'a language alone' => ['ru', 'ru'];
        yield 'the region of a language is dropped' => ['pt_BR', 'pt'];
        yield 'the script of a language with one is dropped' => ['sr_Latn_RS', 'sr'];
        yield 'mainland China' => ['zh_CN', 'zh-Hans'];
        yield 'Singapore' => ['zh_SG', 'zh-Hans'];
        yield 'Taiwan' => ['zh_TW', 'zh-Hant'];
        yield 'Hong Kong' => ['zh_HK', 'zh-Hant'];
        yield 'Macau' => ['zh_MO', 'zh-Hant'];
        yield 'the traditional script named' => ['zh_Hant', 'zh-Hant'];
        yield 'the script before the region' => ['zh_Hant_TW', 'zh-Hant'];
        yield 'the simplified script in Hong Kong' => ['zh_Hans_HK', 'zh-Hans'];
        yield 'Chinese alone' => ['zh', 'zh-Hans'];
        yield 'a hyphen instead of an underscore' => ['zh-tw', 'zh-Hant'];
    }

    #[DataProvider('languages')]
    public function testNamesTheLanguageOfTheSite(string $language, string $locale): void
    {
        self::assertSame($locale, BrowserLanguage::toLocale($language));
    }
}
