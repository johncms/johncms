<?php

declare(strict_types=1);

namespace Johncms\System\i18n\Coverage;

/**
 * A string of a template a language has no translation of.
 */
final readonly class MissingTranslationDTO
{
    /**
     * @param list<string> $references Where the string is used: path:line from the root of the site.
     */
    public function __construct(
        public string $original,
        public ?string $plural,
        public ?string $context,
        public array $references,
    ) {
    }
}
