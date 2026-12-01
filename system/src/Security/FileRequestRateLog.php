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
 * Fixed-size records keep the tallies independent of the User-Agent text in the companion bucket.
 */
final class FileRequestRateLog implements RequestRateLogInterface, ResetInterface
{
    private const BUCKET_DURATION = 60;
    private const ACTIVITY_WINDOW = 300;
    private const BUCKET_COUNT = 6;
    private const RECORD_SIZE = 31;
    private const USER_AGENT_MAX_BYTES = 512;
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
            $newBucket = $first === null || intdiv($first['time'], self::BUCKET_DURATION) < $minute;
            if ($newBucket) {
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
            [$offset, $length] = $this->storeUserAgent($this->bucketFile($minute), $userAgent, $newBucket);
            fwrite($handle, pack('LLCa16LS', $this->toLong($ip), $now, (int) $countForRate, $fingerprint, $offset, $length));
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

    public function recentUserAgents(string $ip, int $limit): array
    {
        $address = ip2long($ip);
        if ($address === false || $limit < 1) {
            return [];
        }

        $agents = [];
        foreach ($this->recentEntries() as $entry) {
            if ($entry['ip'] !== $address || $entry['length'] === 0) {
                continue;
            }

            $fingerprint = $entry['agent'];
            $text = $agents[$fingerprint] ?? $this->readUserAgent($entry['file'], $entry['offset'], $entry['length']);
            if ($text === null) {
                continue;
            }

            unset($agents[$fingerprint]);
            $agents[$fingerprint] = $text;
            if (count($agents) > $limit) {
                array_shift($agents);
            }
        }

        return array_reverse(array_values($agents));
    }

    /** @return iterable<array{ip: int, time: int, rate: bool, agent: string, offset: int, length: int, file: string}> */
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
                        yield $entry + ['file' => $file];
                    }
                }
            } finally {
                fclose($handle);
            }
        }
    }

    /**
     * @param resource $handle
     * @return array{ip: int, time: int, rate: bool, agent: string, offset: int, length: int}|null
     */
    private function readEntry($handle): ?array
    {
        $block = fread($handle, self::RECORD_SIZE);
        if ($block === false || strlen($block) !== self::RECORD_SIZE) {
            return null;
        }

        $entry = unpack('Lip/Ltime/Crate/a16agent/Loffset/Slength', $block);

        return $entry === false ? null : [
            'ip'     => $entry['ip'],
            'time'   => $entry['time'],
            'rate'   => $entry['rate'] !== 0,
            'agent'  => $entry['agent'],
            'offset' => $entry['offset'],
            'length' => $entry['length'],
        ];
    }

    /**
     * The caller holds the lock on the request bucket during both the write and the rotation.
     *
     * @return array{int, int} Byte offset and length in the companion bucket.
     */
    private function storeUserAgent(string $file, string $agent, bool $newBucket): array
    {
        $file .= '.ua';
        if ($agent === '' && (! $newBucket || ! is_file($file))) {
            return [0, 0];
        }

        $handle = fopen($file, $newBucket ? 'w+b' : 'c+b');
        if ($handle === false) {
            return [0, 0];
        }

        try {
            if ($agent === '' || fseek($handle, 0, SEEK_END) !== 0) {
                return [0, 0];
            }

            $text = mb_strcut(mb_scrub($agent, 'UTF-8'), 0, self::USER_AGENT_MAX_BYTES, 'UTF-8');
            $offset = ftell($handle);
            if ($offset === false || $offset > 0xffffffff || fwrite($handle, $text) !== strlen($text)) {
                return [0, 0];
            }

            return [$offset, strlen($text)];
        } finally {
            fclose($handle);
        }
    }

    private function readUserAgent(string $file, int $offset, int $length): ?string
    {
        // recentEntries() still holds the shared request bucket lock when the text is read.
        $file .= '.ua';
        if (! is_file($file) || $length > self::USER_AGENT_MAX_BYTES) {
            return null;
        }

        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            if (fseek($handle, $offset) !== 0) {
                return null;
            }

            $text = fread($handle, $length);

            return $text === false || strlen($text) !== $length ? null : $text;
        } finally {
            fclose($handle);
        }
    }

    private function toLong(string $ip): int
    {
        $ipv4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: self::FALLBACK_IP;

        return (int) sprintf('%u', ip2long($ipv4));
    }

    private function bucketFile(int $minute): string
    {
        return ($this->cacheFile ?? CACHE_PATH . 'ip-requests-v3.cache') . '.' . ($minute % self::BUCKET_COUNT);
    }
}
