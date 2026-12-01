<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use Johncms\Security\FileRequestRateLog;
use PHPUnit\Framework\TestCase;

final class FileRequestRateLogTest extends TestCase
{
    private string $cacheFile;

    protected function setUp(): void
    {
        $this->cacheFile = sys_get_temp_dir() . '/johncms-request-rate-' . bin2hex(random_bytes(4)) . '.cache';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->cacheFile . '.*') ?: [] as $file) {
            unlink($file);
        }
    }

    public function testEveryRequestIsRecorded(): void
    {
        $log = $this->makeLog();
        $log->record('10.0.0.1');
        $log->record('10.0.0.1');
        $log->record('10.0.0.2');

        self::assertSame(['10.0.0.1', '10.0.0.1', '10.0.0.2'], $this->makeLog()->recentAddresses());
    }

    public function testTheReaderSeesWhatAnotherProcessWrote(): void
    {
        $this->makeLog()->record('10.0.0.1');

        self::assertSame(['10.0.0.1'], $this->makeLog()->recentAddresses());
    }

    public function testPageRequestsAndUserAgentsUseTheSameFiveMinuteWindow(): void
    {
        $now = time();
        $this->seedEntry('10.0.0.9', $now - 301, 'expired');
        $this->seedEntry('10.0.0.2', $now - 240, 'older address');
        $this->seedEntry('10.0.0.1', $now - 90, 'older User-Agent');
        $this->seedEntry('10.0.0.1', $now - 10, 'recent User-Agent');

        $log = $this->makeLog();

        self::assertSame(['10.0.0.2', '10.0.0.1', '10.0.0.1'], $log->recentAddresses());
        self::assertSame(
            ['10.0.0.2' => 1, '10.0.0.1' => 2],
            $log->recentUserAgentCounts(['10.0.0.1', '10.0.0.2', '10.0.0.9'])
        );
    }

    public function testUserAgentsAreCountedExactlyPerRequestedIp(): void
    {
        $log = $this->makeLog();
        $log->record('10.0.0.1', 'Firefox/120.0');
        $log->record('10.0.0.1', 'Firefox/120.0');
        $log->record('10.0.0.1', 'firefox/120.0');
        $log->record('10.0.0.1');
        $log->record('10.0.0.2', 'Chrome/120.0');

        self::assertSame(['10.0.0.1' => 2], $this->makeLog()->recentUserAgentCounts(['10.0.0.1']));
        self::assertSame([], $log->recentUserAgentCounts(['10.0.0.3']));
        self::assertSame([], $log->recentUserAgentCounts([]));
    }

    public function testMediaRequestsContributeUserAgentsWithoutChangingTheRequestRate(): void
    {
        $log = $this->makeLog();
        $log->record('10.0.0.1', 'Page browser');
        $log->record(ip: '10.0.0.1', userAgent: 'Media browser', countForRate: false);

        self::assertSame(['10.0.0.1'], $log->recentAddresses());
        self::assertSame(['10.0.0.1' => 2], $log->recentUserAgentCounts(['10.0.0.1']));
    }

    public function testWritingReusesAnExpiredBucket(): void
    {
        $now = time();
        for ($offset = 360; $offset < 720; $offset += 60) {
            $this->seedEntry('10.0.0.1', $now - $offset, 'expired');
        }

        $this->makeLog()->record('10.0.0.1', 'recent');

        $files = glob($this->cacheFile . '.*') ?: [];
        self::assertCount(6, $files);
        foreach ($files as $file) {
            self::assertSame(25, filesize($file));
        }
        self::assertSame(['10.0.0.1' => 1], $this->makeLog()->recentUserAgentCounts(['10.0.0.1']));
    }

    public function testAnEmptyLogReadsAsAnEmptyList(): void
    {
        self::assertSame([], $this->makeLog()->recentAddresses());
    }

    /**
     * The record format holds an unsigned-int IPv4 address, so anything else degrades to the
     * loopback address — the behaviour this log had while it lived in Environment.
     */
    public function testAnAddressThatIsNotIpv4IsLoggedAsLoopback(): void
    {
        $log = $this->makeLog();
        $log->record('2001:db8::1');
        $log->record('');

        self::assertSame(['127.0.0.1', '127.0.0.1'], $log->recentAddresses());
    }

    private function seedEntry(string $ip, int $timestamp, string $agent): void
    {
        file_put_contents(
            $this->cacheFile . '.' . (intdiv($timestamp, 60) % 6),
            pack('LLCa16', ip2long($ip), $timestamp, 1, substr(hash('sha256', $agent, true), 0, 16)),
            FILE_APPEND
        );
    }

    private function makeLog(): FileRequestRateLog
    {
        return new FileRequestRateLog($this->cacheFile);
    }
}
