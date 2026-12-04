<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Johncms\Cache\CacheInterface;

/**
 * Counts the notifications an author's mentions caused in the current hour, in the cache: the
 * counter is worthless once the hour is over, and losing it costs a few notifications more.
 */
final readonly class MentionRateLimiter
{
    private const string PREFIX = 'mentions.sent.';
    private const int WINDOW = 3600;

    public function __construct(private CacheInterface $cache)
    {
    }

    /**
     * How many of the wanted notifications the author may still cause, counted as caused.
     */
    public function take(int $authorId, int $wanted, int $perHour): int
    {
        if ($perHour === 0) {
            return $wanted;
        }

        $now = time();
        $key = self::PREFIX . $authorId;
        $state = $this->cache->get($key);
        if (! is_array($state) || ($state['until'] ?? 0) <= $now) {
            $state = ['count' => 0, 'until' => $now + self::WINDOW];
        }

        $allowed = max(0, min($wanted, $perHour - (int) $state['count']));
        if ($allowed > 0) {
            $state['count'] = (int) $state['count'] + $allowed;
            $this->cache->set($key, $state, max(1, (int) $state['until'] - $now));
        }

        return $allowed;
    }
}
