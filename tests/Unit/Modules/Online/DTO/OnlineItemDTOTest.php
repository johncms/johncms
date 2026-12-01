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
        yield 'browser and OS' => ['Mozilla/5.0 (Linux; Android 14) Chrome/120.0 Safari/537.36', 'Chrome · Android'];
        yield 'Edge takes precedence over Chrome' => ['Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Edg/120.0', 'Edge · Windows'];
        yield 'bot takes precedence over browser and OS' => ['Mozilla/5.0 (Linux) Chrome/120.0 (compatible; Googlebot-Image/1.0)', 'Googlebot-Image'];
        yield 'browser only' => ['Firefox/120.0', 'Firefox'];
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
