<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

/**
 * The same messages in every language they are translated into, to be written to the database once
 * as the start of a text the administrator edits later (see LocalizedText).
 */
final readonly class MessageTranslations
{
    private const string SOURCE_LANGUAGE = 'en';

    public function __construct(private Translator $translator)
    {
    }

    /**
     * A language that lacks a translation is left out, rather than given the English text as if it
     * were its own.
     *
     * @param string                          $localesPath The folder of the dictionaries, which says the languages.
     * @param callable(): array<string, string> $messages  Translates the messages: called once per language, so
     *                                                     that they stay literals the scanner can collect.
     * @return array<string, array<string, string>> For each message its texts by the code of the language.
     */
    public function collect(string $localesPath, callable $messages): array
    {
        $current = $this->translator->getLocale();
        $texts = [];

        try {
            $this->translator->setLocale(self::SOURCE_LANGUAGE);
            $source = $messages();
            foreach ($source as $key => $text) {
                $texts[$key] = [self::SOURCE_LANGUAGE => $text];
            }

            foreach (glob($localesPath . '/*.lng.php') ?: [] as $file) {
                $language = basename($file, '.lng.php');
                $this->translator->setLocale($language);
                foreach ($messages() as $key => $text) {
                    if ($text !== $source[$key]) {
                        $texts[$key][$language] = $text;
                    }
                }
            }
        } finally {
            $this->translator->setLocale($current);
        }

        return $texts;
    }
}
