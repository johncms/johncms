<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

/**
 * The language of the site a language of the browser asks for.
 *
 * The site names a language by its code alone, except where one language is written in two
 * scripts: Chinese is zh-Hans (simplified) and zh-Hant (traditional). A browser rarely names the
 * script and names the region instead, so the region decides which of the two it reads.
 */
final class BrowserLanguage
{
    /** Regions where Chinese is written in traditional characters. */
    private const array TRADITIONAL_CHINESE_REGIONS = ['TW', 'HK', 'MO'];

    /**
     * @param string $language As the request gives it: zh_Hant_TW, zh_CN, pt_BR, en.
     */
    public static function toLocale(string $language): string
    {
        $parts = explode('_', str_replace('-', '_', $language));
        $code = strtolower($parts[0]);

        if ($code !== 'zh') {
            return $code;
        }

        foreach (array_slice($parts, 1) as $part) {
            if (strcasecmp($part, 'Hant') === 0 || in_array(strtoupper($part), self::TRADITIONAL_CHINESE_REGIONS, true)) {
                return 'zh-Hant';
            }

            if (strcasecmp($part, 'Hans') === 0) {
                return 'zh-Hans';
            }
        }

        // Chinese with neither a script nor a region of the traditional one is the simplified.
        return 'zh-Hans';
    }
}
