<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Application\DTO;

use Twig\Markup;

final readonly class OnlineItemDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $isOnline,
        public string $profileUrl,
        public string $role,
        public string $lastVisit,
        public ?int $pageChanges,
        public string $sessionDuration,
        // A link to where the visitor is, markup by contract; null when there is nothing to show.
        public ?Markup $placeName,
        public string $ip,
        public string $ipViaProxy,
        public string $browser,
    ) {
    }

    public function getClientSummary(): string
    {
        $agent = $this->browser;
        if (preg_match('/\b(Googlebot(?:-Image|-News|-Video)?|bingbot|YandexBot|DuckDuckBot|Baiduspider|Applebot|PetalBot|AhrefsBot|SemrushBot|GPTBot)\b/i', $agent, $bot)) {
            return $bot[1];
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

        return implode(' · ', array_filter([$browser, $os]));
    }
}
