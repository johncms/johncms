<?php

declare(strict_types=1);

namespace Tests\Functional\Admin;

use Johncms\Modules\ModuleMessage;
use Johncms\Modules\ModuleOperationResult;
use Johncms\System\i18n\Translator;
use Tests\Functional\FunctionalTestCase;

/** What an operation on a module did: English in the log, the language of the administrator in the panel. */
final class ModuleMessagesTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(Translator::class)->setLocale('ru');
    }

    public function testTheStepsAreTranslatedForThePanelOnly(): void
    {
        $result = (new ModuleOperationResult())->done(
            ModuleMessage::translatable('switch the module off'),
            ModuleMessage::translatable('its tables and data are untouched')
        );

        self::assertSame(
            [['step' => 'switch the module off', 'outcome' => 'done', 'detail' => 'its tables and data are untouched']],
            $result->steps()
        );
        self::assertSame(
            [['step' => 'Выключение модуля', 'outcome' => 'done', 'detail' => 'его таблицы и данные не тронуты']],
            $result->translatedSteps()
        );
    }

    public function testTheReasonOfAFailureTakesItsArguments(): void
    {
        $result = (new ModuleOperationResult())->append((new ModuleOperationResult())->failed(
            ModuleMessage::translatable('install the module'),
            ModuleMessage::translatable(
                'The alias "%s" is reserved: it names %s.',
                'theme',
                ModuleMessage::translatable('the templates of the theme')
            )
        ));

        self::assertFalse($result->isSuccessful());
        self::assertSame('The alias "theme" is reserved: it names the templates of the theme.', (string) $result->error());
        self::assertSame('Псевдоним «theme» зарезервирован: он обозначает шаблоны темы.', $result->error()?->translated());
    }

    /** What an exception said is shown as it is, a percent sign included. */
    public function testATextOfAnExceptionIsNotAFormat(): void
    {
        $message = ModuleMessage::verbatim('Disk is 100% full, %s');

        self::assertSame('Disk is 100% full, %s', (string) $message);
        self::assertSame('Disk is 100% full, %s', $message->translated());
    }
}
