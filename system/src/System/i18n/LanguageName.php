<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

use Locale;

/**
 * The name of a language of the site in the language of the interface, to stand beside its own
 * name where an administrator picks languages: "ไทย" alone says nothing to one who does not read
 * Thai.
 *
 * The names come from ICU, so they need no translation of the site. Without the intl extension
 * there is no such name, and the page shows the own name alone.
 */
final class LanguageName
{
    /**
     * The variety the site is translated into, where the code alone names another: the Spanish
     * of the site is that of Latin America, its Portuguese is Brazilian, its Serbian is Latin.
     */
    private const array ICU_LOCALES = [
        'es' => 'es-419',
        'pt' => 'pt-BR',
        'sr' => 'sr-Latn',
    ];

    /**
     * The name of the language in the language of the interface, or null when there is none or
     * when it would repeat the own name: Russian in a Russian interface needs no second name.
     */
    public static function inInterface(string $code, string $ownName, string $interfaceLocale): ?string
    {
        $name = self::translatedName($code) ?? self::icuName($code, $interfaceLocale);

        if ($name === null || mb_strtolower($name) === mb_strtolower($ownName)) {
            return null;
        }

        return $name;
    }

    private static function icuName(string $code, string $locale): ?string
    {
        if (! extension_loaded('intl')) {
            return null;
        }

        $icuCode = self::ICU_LOCALES[$code] ?? $code;
        $name = Locale::getDisplayName($icuCode, self::ICU_LOCALES[$locale] ?? $locale);

        // ICU gives the code back for a language it does not know.
        if ($name === '' || strcasecmp($name, $icuCode) === 0) {
            return null;
        }

        // A name that heads a line starts with a capital, though in a sentence many languages
        // write it in lower case: "тайский", "español".
        return mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
    }

    /**
     * ICU names the two Chinese by their scripts, which some languages read awkwardly — in Russian
     * "китайский (упрощенная)". A translation of the site says it better where there is one, and
     * ICU stays for the languages without it.
     */
    private static function translatedName(string $code): ?string
    {
        [$translated, $english] = match ($code) {
            'zh-Hans' => [d__('system', 'Simplified Chinese'), 'Simplified Chinese'],
            'zh-Hant' => [d__('system', 'Traditional Chinese'), 'Traditional Chinese'],
            default   => [null, null],
        };

        return $translated !== null && $translated !== $english ? $translated : null;
    }
}
