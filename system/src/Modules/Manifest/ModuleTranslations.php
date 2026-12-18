<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Manifest;

/**
 * Where the translatable strings of a module are, for the scanner that writes its .pot.
 *
 * Only the directories code lives in by convention, so tests, fixtures, a vendor directory or
 * anything generated inside the module never leak into the template. A module laid out otherwise
 * lists its own paths in module.php, and the list replaces the default rather than adding to it.
 */
final readonly class ModuleTranslations
{
    /** @var list<string> */
    public const array DEFAULT_SOURCES = ['src', 'templates', 'config'];

    /**
     * @param list<string> $sources Directories and files, relative to the module directory.
     */
    public function __construct(public array $sources = self::DEFAULT_SOURCES)
    {
    }
}
