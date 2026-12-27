<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules;

use Gettext\TranslatorFunctions;
use Johncms\System\i18n\Translator;
use Stringable;

/**
 * A sentence about a module, translated only where it is shown.
 *
 * Some of them are put together while the registry works out the modules to load, before there is a
 * translator, and the same sentence goes to the log and to the console in English and to the panel
 * in the language of the administrator.
 */
final readonly class ModuleMessage implements Stringable
{
    /**
     * @param list<string|int|self> $arguments
     */
    private function __construct(
        private string $message,
        private array $arguments,
        private bool $verbatim = false,
    ) {
    }

    /**
     * The scanner of the translations collects the calls of this method, so the message is a literal.
     */
    public static function translatable(string $message, string|int|self ...$arguments): self
    {
        return new self($message, array_values($arguments));
    }

    /** A text nobody translates: what an exception said. */
    public static function verbatim(string $message): self
    {
        return new self(message: $message, arguments: [], verbatim: true);
    }

    /** In English, for the log and the console. */
    public function __toString(): string
    {
        return $this->verbatim ? $this->message : vsprintf($this->message, array_map(
            static fn (string|int|self $argument): string|int => $argument instanceof self ? (string) $argument : $argument,
            $this->arguments
        ));
    }

    /** In the language of the visitor. */
    public function translated(): string
    {
        if ($this->verbatim) {
            return $this->message;
        }

        return vsprintf(
            TranslatorFunctions::getTranslator()->dgettext(Translator::SYSTEM_DOMAIN, $this->message),
            array_map(
                static fn (string|int|self $argument): string|int => $argument instanceof self ? $argument->translated() : $argument,
                $this->arguments
            )
        );
    }
}
