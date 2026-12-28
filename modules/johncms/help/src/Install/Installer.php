<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Help\Install;

use Gettext\TranslatorFunctions;
use Johncms\Modules\Help\Application\UseCases\ImportAvatarsUseCase;
use Johncms\Modules\Installer as ModuleInstaller;
use Johncms\System\i18n\Translator;

class Installer extends ModuleInstaller
{
    /** Runs on a fresh installation as well: the installer of the site finishes with system:update. */
    public function update(string $from, string $to): void
    {
        // The names of the shipped sets are written in every language of the module.
        $translator = TranslatorFunctions::getTranslator();
        if ($translator instanceof Translator) {
            $translator->addTranslationDomain('help', dirname(__DIR__, 2) . '/locale', false);
        }

        di(ImportAvatarsUseCase::class)->execute();
    }

    public function uninstall(): void
    {
    }
}
