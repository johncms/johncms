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
    /** @return array{bot: string, browser: string, os: string} Unrecognized fields are empty. */
    public static function parse(string $agent): array
    {
        if (preg_match('/\b(Googlebot(?:-Image|-News|-Video)?|bingbot|YandexBot|DuckDuckBot|Baiduspider|Applebot|PetalBot|AhrefsBot|SemrushBot|GPTBot)\b/i', $agent, $bot)) {
            return ['bot' => $bot[1], 'browser' => '', 'os' => ''];
        }

        $browser = match (true) {
            preg_match('~(?:Edg(?:A|iOS)?|Edge)/~i', $agent) === 1 => 'Edge',
            preg_match('~(?:OPR|Opera)/~i', $agent) === 1 => 'Opera',
            stripos($agent, 'SamsungBrowser/') !== false => 'Samsung Internet',
            preg_match('~(?:Firefox|FxiOS)/~i', $agent) === 1 => 'Firefox',
            preg_match('~(?:Chrome|CriOS)/~i', $agent) === 1 => 'Chrome',
            stripos($agent, 'Chromium/') !== false => 'Chromium',
            stripos($agent, 'Safari/') !== false => 'Safari',
            preg_match('/MSIE |Trident\//i', $agent) === 1 => 'Internet Explorer',
            default => '',
        };
        $os = match (true) {
            stripos($agent, 'Android') !== false => 'Android',
            preg_match('/iPhone|iPad|iPod/i', $agent) === 1 => 'iOS',
            stripos($agent, 'Windows') !== false => 'Windows',
            stripos($agent, 'CrOS') !== false => 'ChromeOS',
            stripos($agent, 'Mac OS X') !== false => 'macOS',
            stripos($agent, 'Linux') !== false => 'Linux',
            default => '',
        };

        return ['bot' => '', 'browser' => $browser, 'os' => $os];
    }
}
