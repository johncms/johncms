<?php

declare(strict_types=1);

namespace Tests\Unit\System\i18n;

use Gettext\Generator\ArrayGenerator;
use Gettext\Loader\PoLoader;
use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\System\i18n\LanguageName;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('intl')]
final class LanguageNameTest extends TestCase
{
    protected function setUp(): void
    {
        TranslatorFunctions::register(new Translator());
    }

    public function testNamesALanguageInTheLanguageOfTheInterface(): void
    {
        self::assertSame('Тайский', LanguageName::inInterface('th', 'ไทย', 'ru'));
        self::assertSame('Thai', LanguageName::inInterface('th', 'ไทย', 'en'));
    }

    /**
     * The code of the site names the language, the variety it is translated into is another.
     */
    public function testNamesTheVarietyTheSiteIsTranslatedInto(): void
    {
        self::assertSame('Spanish (Latin America)', LanguageName::inInterface('es', 'Español', 'en'));
        self::assertSame('Portuguese (Brazil)', LanguageName::inInterface('pt', 'Português', 'en'));
        self::assertSame('Serbian (Latin)', LanguageName::inInterface('sr', 'Srpski', 'en'));
    }

    public function testSaysNothingWhereTheNameWouldRepeatTheOwnOne(): void
    {
        self::assertNull(LanguageName::inInterface('ru', 'Русский', 'ru'));
    }

    public function testSaysNothingOfALanguageIcuDoesNotKnow(): void
    {
        self::assertNull(LanguageName::inInterface('xx', 'Xx', 'en'));
    }

    public function testTakesTheTranslationOfTheSiteForChineseWhereThereIsOne(): void
    {
        self::assertSame('Chinese (Simplified)', LanguageName::inInterface('zh-Hans', '简体中文', 'en'));

        $translations = (new PoLoader())->loadString(
            "msgid \"\"\nmsgstr \"\"\n\"Language: ru\\n\"\n\nmsgid \"Simplified Chinese\"\nmsgstr \"Китайский упрощённый\"\n"
        );
        $translations->setDomain('system');
        TranslatorFunctions::register((new Translator())->addTranslations((new ArrayGenerator())->generateArray($translations)));

        self::assertSame('Китайский упрощённый', LanguageName::inInterface('zh-Hans', '简体中文', 'ru'));
        self::assertSame('Китайский (традиционная)', LanguageName::inInterface('zh-Hant', '繁體中文', 'ru'));
    }
}
