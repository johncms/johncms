<?php

declare(strict_types=1);

namespace Tests\Unit\i18n;

use Gettext\Generator\ArrayGenerator;
use Gettext\Loader\PoLoader;
use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\View\Twig\Extension\I18nExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * A string under a context goes the whole way: from msgctxt of a .po, through the dictionary the
 * compile step writes, to the template — and is told apart from the same word without one.
 */
final class ContextTranslationTest extends TestCase
{
    private const string PO = <<<'PO'
        msgid ""
        msgstr ""
        "Language: ru\n"
        "Plural-Forms: nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);\n"

        msgid "Close"
        msgstr "Закрыть"

        msgctxt "device"
        msgid "Close"
        msgstr "Выйти"

        msgctxt "device"
        msgid "%d device"
        msgid_plural "%d devices"
        msgstr[0] "%d устройство"
        msgstr[1] "%d устройства"
        msgstr[2] "%d устройств"
        PO;

    protected function setUp(): void
    {
        $translations = (new PoLoader())->loadString(self::PO);
        $translations->setDomain('admin');
        $translator = (new Translator())->addTranslations((new ArrayGenerator())->generateArray($translations));
        $translator->defaultDomain('admin');

        TranslatorFunctions::register($translator);
    }

    protected function tearDown(): void
    {
        TranslatorFunctions::register(new Translator());
    }

    public function testTheTemplateTellsTheContextApart(): void
    {
        self::assertSame(
            'Закрыть|Выйти|Выйти|5 устройств|2 устройства',
            $this->render(
                "{{ __('Close') }}|{{ p__('device', 'Close') }}|{{ dp__('admin', 'device', 'Close') }}"
                . "|{{ np__('device', '%d device', '%d devices', 5, 5) }}"
                . "|{{ dnp__('admin', 'device', '%d device', '%d devices', 2, 2) }}"
            )
        );
    }

    public function testPhpTellsTheContextApart(): void
    {
        self::assertSame('Закрыть', __('Close'));
        self::assertSame('Выйти', p__('device', 'Close'));
    }

    /**
     * An untranslated context falls back to the English text, as a message without one does.
     */
    public function testAnUnknownContextFallsBackToTheMessage(): void
    {
        self::assertSame('Close', $this->render("{{ p__('dialog', 'Close') }}"));
    }

    private function render(string $template): string
    {
        $twig = new Environment(new ArrayLoader(['page' => $template]));
        $twig->addExtension(new I18nExtension());

        return $twig->render('page');
    }
}
