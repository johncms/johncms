<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Online\DTO;

use Johncms\Modules\Online\Application\DTO\OnlineItemDTO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OnlineItemDTOTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function clientSummaries(): iterable
    {
        yield 'browser and OS' => ['Mozilla/5.0 (Linux; Android 14) Chrome/120.0 Safari/537.36', 'Chrome 120.0 · Android'];
        yield 'Edge takes precedence over Chrome' => ['Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Edg/121.0.2277.83', 'Edge 121.0.2277.83 · Windows'];
        yield 'bot takes precedence over browser and OS' => ['Mozilla/5.0 (Linux) Chrome/120.0 (compatible; Googlebot-Image/1.0)', 'Googlebot-Image'];
        yield 'browser only' => ['Firefox/120.0', 'Firefox 120.0'];
        yield 'Safari marketing version' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_6) Version/26.0 Mobile/15E148 Safari/604.1', 'Safari 26.0 · iOS'];
        yield 'Safari without version' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/605.1.15', 'Safari · macOS'];
        yield 'legacy Opera marketing version' => ['Opera/9.80 (Windows NT 6.1) Presto/2.12.388 Version/12.16', 'Opera 12.16 · Windows'];
        yield 'Internet Explorer with Trident' => ['Mozilla/5.0 (Windows NT 6.3; Trident/7.0; rv:11.0) like Gecko', 'Internet Explorer 11.0 · Windows'];
        yield 'OS only' => ['Mozilla/5.0 (X11; Linux x86_64)', 'Linux'];
        yield 'unrecognized agent' => ['custom-client/1.0', ''];
        yield 'empty agent' => ['', ''];
    }

    #[DataProvider('clientSummaries')]
    public function testClientSummary(string $agent, string $expected): void
    {
        $item = new OnlineItemDTO(
            id:              0,
            name:            'Guest',
            isOnline:        true,
            profileUrl:      '',
            role:            '',
            lastVisit:       '',
            pageChanges:     0,
            sessionDuration: '',
            placeName:       null,
            ip:              '',
            ipViaProxy:      '',
            browser:         $agent,
        );

        self::assertSame($expected, $item->getClientSummary());
    }
}
