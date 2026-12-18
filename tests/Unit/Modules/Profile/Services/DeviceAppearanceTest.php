<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Profile\Services;

use Johncms\Modules\Profile\Application\Services\DeviceAppearance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The icon and the tint of a device in "my devices", guessed from its User-Agent.
 */
final class DeviceAppearanceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function devices(): iterable
    {
        yield 'an Android phone' => [
            'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
            'smartphone',
            'android',
        ];
        // Google asks the browsers of tablets to leave "Mobile" out.
        yield 'an Android tablet' => [
            'Mozilla/5.0 (Linux; Android 13; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36',
            'tablet',
            'android',
        ];
        yield 'an iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
            'smartphone',
            'apple',
        ];
        yield 'an iPad' => [
            'Mozilla/5.0 (iPad; CPU OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1',
            'tablet',
            'apple',
        ];
        yield 'a Mac' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'laptop',
            'apple',
        ];
        yield 'a Chromebook' => [
            'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'laptop',
            'chromeos',
        ];
        yield 'a Windows computer' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
            'monitor',
            'windows',
        ];
        yield 'a Linux computer' => [
            'Mozilla/5.0 (X11; Linux x86_64; rv:160.0) Gecko/20100101 Firefox/160.0',
            'monitor',
            'linux',
        ];
        yield 'a script' => ['curl/8.7.1', 'terminal', ''];
        yield 'nothing recognisable' => ['preview', 'circle-help', ''];
        yield 'nothing at all' => ['', 'circle-help', ''];
    }

    #[DataProvider('devices')]
    public function testTheDeviceIsShownByItsKindAndSystem(string $userAgent, string $icon, string $tone): void
    {
        self::assertSame(['icon' => $icon, 'tone' => $tone], (new DeviceAppearance())->of($userAgent));
    }
}
