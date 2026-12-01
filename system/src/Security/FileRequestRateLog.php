<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Security;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Six rotating minute buckets cover the five-minute window, including the oldest partial minute.
 * Each entry holds an IPv4 address, a timestamp, a request-rate flag and a 128-bit fingerprint of the User-Agent.
 */
final class FileRequestRateLog implements RequestRateLogInterface, ResetInterface
{
    private const BUCKET_DURATION = 60;
    private const ACTIVITY_WINDOW = 300;
    private const BUCKET_COUNT = 6;
    private const RECORD_SIZE = 25;
    private const FALLBACK_IP = '127.0.0.1';

    /** @var list<string>|null */
    private ?array $snapshot = null;

    public function __construct(private readonly ?string $cacheFile = null)
    {
    }

    public function reset(): void
    {
        $this->snapshot = null;
    }

    public function record(string $ip, string $userAgent = '', bool $countForRate = true): void
    {
        $this->reset();
        $now = time();
        $minute = intdiv($now, self::BUCKET_DURATION);
        $handle = fopen($this->bucketFile($minute), 'c+b');
        if ($handle === false) {
            return;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return;
            }

            $first = $this->readEntry($handle);
            if ($first === null || intdiv($first['time'], self::BUCKET_DURATION) < $minute) {
                if (! ftruncate($handle, 0)) {
                    return;
                }
            } elseif (intdiv($first['time'], self::BUCKET_DURATION) > $minute) {
                return;
            }

            // Ignore a partial record left at the end of the bucket by an interrupted write.
            fseek($handle, 0, SEEK_END);
            $size = ftell($handle);
            if ($size === false || fseek($handle, $size - ($size % self::RECORD_SIZE)) !== 0) {
                return;
            }

            $fingerprint = $userAgent === '' ? '' : substr(hash('sha256', $userAgent, true), 0, 16);
            fwrite($handle, pack('LLCa16', $this->toLong($ip), $now, (int) $countForRate, $fingerprint));
        } finally {
            fclose($handle);
        }
    }

    public function recentAddresses(): array
    {
        if ($this->snapshot === null) {
            $this->snapshot = [];
            foreach ($this->recentEntries() as $entry) {
                if ($entry['rate']) {
                    $this->snapshot[] = long2ip($entry['ip']);
                }
            }
        }

        return $this->snapshot;
    }

    public function recentUserAgentCounts(array $ips): array
    {
        if ($ips === []) {
            return [];
        }

        $wanted = array_fill_keys($ips, true);
        $fingerprints = [];
        foreach ($this->recentEntries() as $entry) {
            $ip = long2ip($entry['ip']);
            if (isset($wanted[$ip]) && trim($entry['agent'], "\0") !== '') {
                $fingerprints[$ip][$entry['agent']] = true;
            }
        }

        return array_map(count(...), $fingerprints);
    }

    /** @return iterable<array{ip: int, time: int, rate: bool, agent: string}> */
    private function recentEntries(): iterable
    {
        $now = time();
        $since = $now - self::ACTIVITY_WINDOW;
        $firstMinute = intdiv($since, self::BUCKET_DURATION);
        $lastMinute = intdiv($now, self::BUCKET_DURATION);

        for ($minute = $firstMinute; $minute <= $lastMinute; $minute++) {
            $file = $this->bucketFile($minute);
            if (! is_file($file)) {
                continue;
            }

            $handle = fopen($file, 'rb');
            if ($handle === false) {
                continue;
            }

            try {
                if (! flock($handle, LOCK_SH)) {
                    continue;
                }

                while (($entry = $this->readEntry($handle)) !== null) {
                    if ($entry['time'] >= $since && $entry['time'] <= $now) {
                        yield $entry;
                    }
                }
            } finally {
                fclose($handle);
            }
        }
    }

    /**
     * @param resource $handle
     * @return array{ip: int, time: int, rate: bool, agent: string}|null
     */
    private function readEntry($handle): ?array
    {
        $block = fread($handle, self::RECORD_SIZE);
        if ($block === false || strlen($block) !== self::RECORD_SIZE) {
            return null;
        }

        $entry = unpack('Lip/Ltime/Crate/a16agent', $block);

        return $entry === false ? null : [
            'ip'    => $entry['ip'],
            'time'  => $entry['time'],
            'rate'  => $entry['rate'] !== 0,
            'agent' => $entry['agent'],
        ];
    }

    private function toLong(string $ip): int
    {
        $ipv4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: self::FALLBACK_IP;

        return (int) sprintf('%u', ip2long($ipv4));
    }

    private function bucketFile(int $minute): string
    {
        return ($this->cacheFile ?? CACHE_PATH . 'ip-requests-v2.cache') . '.' . ($minute % self::BUCKET_COUNT);
    }
}
