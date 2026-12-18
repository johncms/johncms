<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Services;

use Johncms\Utils\UserAgentParser;

/**
 * How a device looks in "my devices": an icon for the kind of device, and a tint for its system,
 * so a list of sessions can be told apart at a glance.
 *
 * Only a guess from the User-Agent. An iPad with a desktop-class Safari says it is a Mac, and an
 * Android tablet is recognised only when its browser leaves "Mobile" out, which not all of them do.
 */
final readonly class DeviceAppearance
{
    /** The systems of phones and tablets. */
    private const array MOBILE_SYSTEMS = ['Android', 'iOS', 'HarmonyOS'];

    /** The systems of laptops more often than of desktops. */
    private const array LAPTOP_SYSTEMS = ['macOS', 'ChromeOS'];

    /** The tint of each system; any other is left neutral. */
    private const array TONES = [
        'Android'   => 'android',
        'HarmonyOS' => 'android',
        'iOS'       => 'apple',
        'macOS'     => 'apple',
        'Windows'   => 'windows',
        'Linux'     => 'linux',
        'ChromeOS'  => 'chromeos',
    ];

    /**
     * @return array{icon: string, tone: string} An icon of the public set, and the tint, empty for none.
     */
    public function of(string $userAgent): array
    {
        $client = UserAgentParser::parse($userAgent);

        // A script or a library signed in: curl, an HTTP client of some language.
        if ($client['bot'] !== '') {
            return ['icon' => 'terminal', 'tone' => ''];
        }

        $os = $client['os'];

        if ($os === '' && $client['browser'] === '') {
            return ['icon' => 'circle-help', 'tone' => ''];
        }

        return ['icon' => $this->icon($os, $userAgent), 'tone' => self::TONES[$os] ?? ''];
    }

    private function icon(string $os, string $userAgent): string
    {
        if (in_array($os, self::MOBILE_SYSTEMS, true)) {
            return $this->isTablet($os, $userAgent) ? 'tablet' : 'smartphone';
        }

        return in_array($os, self::LAPTOP_SYSTEMS, true) ? 'laptop' : 'monitor';
    }

    /**
     * An iPad names itself; an Android tablet is told by the browser leaving "Mobile" out, which is
     * what Google asks of the browsers of tablets.
     */
    private function isTablet(string $os, string $userAgent): bool
    {
        if (preg_match('/iPad|\bTablet\b/i', $userAgent) === 1) {
            return true;
        }

        return $os === 'Android' && stripos($userAgent, 'Mobile') === false;
    }
}
