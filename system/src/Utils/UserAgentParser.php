<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Utils;

final class UserAgentParser
{
    /** Crawlers, link previewers and automation whose names the generic rule cannot catch. */
    private const string KNOWN_BOTS = 'Googlebot(?:-Image|-News|-Video)?|AdsBot-Google(?:-Mobile)?|Mediapartners-Google'
        . '|Google-InspectionTool|GoogleOther|bingbot|YandexBot|Yandex(?:Images|Metrika|Direct|Favicons|Webmaster)'
        . '|DuckDuckBot|Baiduspider|Applebot|PetalBot|AhrefsBot|SemrushBot|GPTBot|ChatGPT-User|Claude-User'
        . '|Perplexity-User|facebookexternalhit|meta-(?:externalagent|externalfetcher|webindexer)|Slurp|Mail\.RU_Bot|vkShare'
        . '|WhatsApp|HeadlessChrome|Chrome-Lighthouse';

    /** Libraries and command-line tools: they put their own name first. */
    private const string HTTP_CLIENTS = 'curl|Wget|python-requests|python-httpx|Python-urllib|aiohttp|Scrapy'
        . '|Go-http-client|okhttp|axios|node-fetch|undici|Java|Apache-HttpClient|libwww-perl|GuzzleHttp'
        . '|PostmanRuntime';

    /**
     * Product tokens of the browsers, checked in order: Chromium-based browsers also send "Chrome/",
     * so each of them must come before Chrome.
     */
    private const array BROWSERS = [
        'Edge'             => 'Edg(?:A|iOS)?|Edge',
        'Opera'            => 'OPR|Opera',
        'Yandex Browser'   => 'YaBrowser',
        'Samsung Internet' => 'SamsungBrowser',
        'UC Browser'       => 'UCBrowser',
        'Vivaldi'          => 'Vivaldi',
        'Huawei Browser'   => 'HuaweiBrowser',
        'MIUI Browser'     => 'MiuiBrowser',
        'Firefox'          => 'Firefox|FxiOS',
        'Chrome'           => 'Chrome|CriOS',
        'Chromium'         => 'Chromium',
    ];

    private const string VERSION_PATTERN = '([0-9]+(?:\.[0-9]+)*)';

    /**
     * Bot holds the name of a crawler or of an HTTP client: anything that is not a person's browser.
     *
     * @return array{bot: string, browser: string, browserVersion: string, os: string} Unrecognized fields are empty.
     */
    public static function parse(string $agent): array
    {
        $bot = self::detectBot($agent);
        if ($bot !== '') {
            return ['bot' => $bot, 'browser' => '', 'browserVersion' => '', 'os' => ''];
        }

        [$browser, $version] = self::detectBrowser($agent);

        return [
            'bot'            => '',
            'browser'        => $browser,
            'browserVersion' => self::shortenVersion($version),
            'os'             => self::detectOs($agent),
        ];
    }

    public static function summarize(string $agent): string
    {
        $client = self::parse($agent);
        $browser = trim($client['browser'] . ' ' . $client['browserVersion']);

        return $client['bot'] ?: implode(' · ', array_filter([$browser, $client['os']]));
    }

    private static function detectBot(string $agent): string
    {
        if (preg_match('/\b(' . self::KNOWN_BOTS . ')\b/i', $agent, $bot)) {
            return $bot[1];
        }

        if (preg_match('~^(' . self::HTTP_CLIENTS . ')/~i', $agent, $bot)) {
            return $bot[1];
        }

        // Any other crawler that names itself as a product token: "ClaudeBot/1.0", "(compatible; SomeSpider)",
        // "Slackbot-LinkExpanding". The token must not be part of a URL or a longer word, so neither
        // "example.com/bot.html" nor the phone model "CUBOT P50" is taken for a bot name.
        if (preg_match('~(?<![\w./-])([a-z][\w-]*?(?:bot|crawler|spider))(?=[-/;)])~i', $agent, $bot)) {
            return $bot[1];
        }

        // A crawler of any name that follows the convention of pointing to the page about it right
        // after its version: "SomeIndexer/1.1 (+https://…)", "SomeIndexer/1.1; +https://…", or with
        // a model between the name and the version, "Qwantify/Bleriot/1.1". No browser puts such a
        // link in its agent.
        if (preg_match('~(?<![\w./-])([a-z][\w.-]*)(?:/[a-z][\w.-]*)*/[0-9][\w.]*\s*(?:\(|;\s*)\+https?://~i', $agent, $bot)) {
            return $bot[1];
        }

        return '';
    }

    /** @return array{string, string} The browser and its full version. */
    private static function detectBrowser(string $agent): array
    {
        foreach (self::BROWSERS as $browser => $tokens) {
            if (preg_match('~(?:' . $tokens . ')/' . self::VERSION_PATTERN . '?~i', $agent, $version)) {
                // Legacy Opera (Presto) sends "Opera/9.80" and the real version in Version/.
                if ($browser === 'Opera' && stripos($agent, 'OPR/') === false) {
                    return [$browser, self::matchVersion('~Version/' . self::VERSION_PATTERN . '~i', $agent) ?: ($version[1] ?? '')];
                }

                return [$browser, $version[1] ?? ''];
            }
        }

        // Some iOS clients send a bare "Safari" token without a version.
        if (preg_match('~\bSafari\b~i', $agent)) {
            return ['Safari', self::matchVersion('~Version/' . self::VERSION_PATTERN . '~i', $agent)];
        }

        if (preg_match('~MSIE ' . self::VERSION_PATTERN . '?|Trident/~i', $agent, $version)) {
            return ['Internet Explorer', $version[1] ?? self::matchVersion('~\brv:' . self::VERSION_PATTERN . '~i', $agent)];
        }

        return ['', ''];
    }

    /** OS versions are left out: browsers freeze them (Windows NT 10.0, Mac OS X 10_15_7, Android 10). */
    private static function detectOs(string $agent): string
    {
        return match (true) {
            preg_match('/HarmonyOS|OpenHarmony/i', $agent) === 1 => 'HarmonyOS',
            stripos($agent, 'Android') !== false => 'Android',
            preg_match('/iPhone|iPad|iPod/i', $agent) === 1 => 'iOS',
            stripos($agent, 'Windows') !== false => 'Windows',
            stripos($agent, 'CrOS') !== false => 'ChromeOS',
            stripos($agent, 'Mac OS X') !== false => 'macOS',
            stripos($agent, 'Linux') !== false => 'Linux',
            default => '',
        };
    }

    private static function matchVersion(string $pattern, string $agent): string
    {
        return preg_match($pattern, $agent, $version) ? $version[1] : '';
    }

    /**
     * Keeps the major and minor parts and drops a zero minor: "131.0.6778.86" becomes "131",
     * "18.7.1" becomes "18.7". Chromium-based browsers send zeros in place of the minor parts anyway.
     */
    private static function shortenVersion(string $version): string
    {
        $parts = array_slice(explode('.', $version), 0, 2);
        if (($parts[1] ?? null) === '0') {
            array_pop($parts);
        }

        return implode('.', $parts);
    }
}
