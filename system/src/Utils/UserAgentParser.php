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
    /** @return array{bot: string, browser: string, browserVersion: string, os: string} Unrecognized fields are empty. */
    public static function parse(string $agent): array
    {
        if (preg_match('/\b(Googlebot(?:-Image|-News|-Video)?|bingbot|YandexBot|DuckDuckBot|Baiduspider|Applebot|PetalBot|AhrefsBot|SemrushBot|GPTBot)\b/i', $agent, $bot)) {
            return ['bot' => $bot[1], 'browser' => '', 'browserVersion' => '', 'os' => ''];
        }

        $versionPattern = '([0-9]+(?:\.[0-9]+)*)';
        $browser = match (true) {
            preg_match("~(?:Edg(?:A|iOS)?|Edge)/$versionPattern?~i", $agent, $version) === 1 => 'Edge',
            preg_match("~(?:OPR|Opera)/$versionPattern?~i", $agent, $version) === 1 => 'Opera',
            preg_match("~SamsungBrowser/$versionPattern?~i", $agent, $version) === 1 => 'Samsung Internet',
            preg_match("~(?:Firefox|FxiOS)/$versionPattern?~i", $agent, $version) === 1 => 'Firefox',
            preg_match("~(?:Chrome|CriOS)/$versionPattern?~i", $agent, $version) === 1 => 'Chrome',
            preg_match("~Chromium/$versionPattern?~i", $agent, $version) === 1 => 'Chromium',
            stripos($agent, 'Safari/') !== false => 'Safari',
            preg_match("~MSIE $versionPattern?|Trident/~i", $agent, $version) === 1 => 'Internet Explorer',
            default => '',
        };

        // Safari and legacy Opera use Version/ for the browser version. Trident uses rv:.
        if ($browser === 'Safari') {
            preg_match("~Version/$versionPattern~i", $agent, $version);
        } elseif ($browser === 'Opera' && stripos($agent, 'OPR/') === false && preg_match("~Version/$versionPattern~i", $agent, $legacyVersion)) {
            $version = $legacyVersion;
        } elseif ($browser === 'Internet Explorer' && ! isset($version[1])) {
            preg_match("~\brv:$versionPattern~i", $agent, $version);
        }

        $os = match (true) {
            stripos($agent, 'Android') !== false => 'Android',
            preg_match('/iPhone|iPad|iPod/i', $agent) === 1 => 'iOS',
            stripos($agent, 'Windows') !== false => 'Windows',
            stripos($agent, 'CrOS') !== false => 'ChromeOS',
            stripos($agent, 'Mac OS X') !== false => 'macOS',
            stripos($agent, 'Linux') !== false => 'Linux',
            default => '',
        };

        return ['bot' => '', 'browser' => $browser, 'browserVersion' => $version[1] ?? '', 'os' => $os];
    }

    public static function summarize(string $agent): string
    {
        $client = self::parse($agent);
        $browser = trim($client['browser'] . ' ' . $client['browserVersion']);

        return $client['bot'] ?: implode(' · ', array_filter([$browser, $client['os']]));
    }
}
