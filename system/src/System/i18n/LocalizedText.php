<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

/**
 * Picks the text to show out of a short text the administrator wrote per language — the name of a
 * set or of a category — kept in one JSON column as `{"en": "Cats", "de": "Katzen"}`.
 */
final readonly class LocalizedText
{
    public function __construct(private Translator $translator)
    {
    }

    /**
     * The text in the language of the interface, else in the default language of the site, else in
     * English, else in any language it is written in. Empty when it is written in none.
     *
     * @param array<string, string> $texts Keyed by the code of the language.
     */
    public function pick(array $texts): string
    {
        $preferred = [$this->translator->getLocale(), (string) config('johncms.lng', 'en'), 'en'];
        foreach ([...$preferred, ...array_keys($texts)] as $language) {
            $text = $texts[$language] ?? '';
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }
}
