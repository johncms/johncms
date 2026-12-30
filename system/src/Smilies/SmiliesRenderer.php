<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Smilies;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Replaces smiley codes in a text with their HTML representation.
 */
final class SmiliesRenderer implements SmiliesRendererInterface, ResetInterface
{
    /** @var array<string, array<string, string>> The maps of HTML, keyed by whether the staff codes are in. */
    private array $html = [];

    public function __construct(private readonly SmiliesMap $smilies)
    {
    }

    public function render(string $text, bool $withAdminSmilies = false): string
    {
        $map = $this->map($withAdminSmilies);

        return $map === [] ? $text : strtr($text, $map);
    }

    public function map(bool $withAdminSmilies = false): array
    {
        $key = $withAdminSmilies ? 'adm' : 'usr';
        if (isset($this->html[$key])) {
            return $this->html[$key];
        }

        $smilies = $this->smilies->get();
        $urls = $withAdminSmilies ? array_merge($smilies['usr'], $smilies['adm']) : $smilies['usr'];
        $stills = $this->smilies->stills();

        return $this->html[$key] = array_map(fn (string $url): string => $this->picture($url, $stills[$url] ?? null), $urls);
    }

    public function reset(): void
    {
        $this->html = [];
    }

    /**
     * A smiley that has a still picture is a shipped one: drawn larger than it is shown, for the
     * dense screens, and still for those who asked their system for less motion.
     */
    private function picture(string $url, ?string $still): string
    {
        if ($still === null) {
            return '<img class="smiley" src="' . $this->address($url) . '" alt="" />';
        }

        // Without the address of the site: when that says http and the page is open over https, the
        // browser corrects a plain image but blocks one inside <picture>.
        return '<picture><source srcset="' . htmlspecialchars($still) . '" media="(prefers-reduced-motion: reduce)" />'
            . '<img class="smiley smiley--emoji" src="' . htmlspecialchars($url) . '" alt="" /></picture>';
    }

    private function address(string $url): string
    {
        $homeUrl = rtrim((string) (config('johncms')['homeurl'] ?? ''), '/');

        // A picture on a disk of its own has a whole address already.
        return htmlspecialchars(str_starts_with($url, '/') ? $homeUrl . $url : $url);
    }
}
