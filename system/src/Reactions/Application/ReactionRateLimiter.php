<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application;

use Johncms\Cache\CacheInterface;

/**
 * Counts the reactions a member put or took back in the current minute, in the cache: the counter
 * is worthless once the minute is over, and losing it lets a few clicks more through.
 */
final readonly class ReactionRateLimiter
{
    public const int PER_MINUTE = 60;

    private const string PREFIX = 'reactions.put.';
    private const int WINDOW = 60;

    public function __construct(private CacheInterface $cache)
    {
    }

    /** Whether the member may react once more, counted as done when they may. */
    public function take(int $userId): bool
    {
        $now = time();
        $key = self::PREFIX . $userId;
        $state = $this->cache->get($key);
        if (! is_array($state) || ($state['until'] ?? 0) <= $now) {
            $state = ['count' => 0, 'until' => $now + self::WINDOW];
        }

        if ((int) $state['count'] >= self::PER_MINUTE) {
            return false;
        }

        $state['count'] = (int) $state['count'] + 1;
        $this->cache->set($key, $state, max(1, (int) $state['until'] - $now));

        return true;
    }
}
