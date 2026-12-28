<?php

declare(strict_types=1);

namespace Tests\Unit\System\i18n;

use Johncms\System\i18n\LocalizedText;
use Johncms\System\i18n\Translator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocalizedTextTest extends TestCase
{
    /** @param array<string, string> $texts */
    #[DataProvider('texts')]
    public function testPicksTheLanguage(string $expected, array $texts): void
    {
        $translator = new Translator();
        $translator->setLocale('de');

        self::assertSame($expected, (new LocalizedText($translator))->pick($texts));
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function texts(): iterable
    {
        yield 'of the interface' => ['Katzen', ['en' => 'Cats', 'de' => 'Katzen']];
        yield 'English' => ['Cats', ['fr' => 'Chats', 'de' => '', 'en' => 'Cats']];
        yield 'any' => ['Chats', ['fr' => 'Chats']];
        yield 'none' => ['', []];
    }
}
