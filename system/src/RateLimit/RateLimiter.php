<?php

declare(strict_types=1);

namespace Johncms\RateLimit;

use Johncms\Database\TransactionManagerInterface;
use Johncms\RateLimit\Domain\RateLimitRepositoryInterface;

/**
 * Counts the actions of a key in a fixed window, in the database: the counter is locked while it
 * is taken from, so requests at once never take more than the limit between them.
 */
final readonly class RateLimiter
{
    /** Two first requests of a key may deadlock on its new row: the one broken off is run again. */
    private const int ATTEMPTS = 3;

    public function __construct(
        private RateLimitRepositoryInterface $counters,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /**
     * How many of the wanted actions the key may still take in its window, counted as taken.
     *
     * @param int $window The length of a window, in seconds; it starts with the first action.
     */
    public function take(string $key, int $wanted, int $limit, int $window): int
    {
        if ($wanted <= 0) {
            return 0;
        }

        return $this->transactions->run(function () use ($key, $wanted, $limit, $window): int {
            $counter = $this->counters->lockCounter($key);
            $now = time();
            if ($counter->until <= $now) {
                $counter->hits = 0;
                $counter->until = $now + $window;
            }

            $allowed = max(0, min($wanted, $limit - $counter->hits));
            if ($allowed > 0) {
                $counter->hits += $allowed;
                $this->counters->save($counter);
            }

            return $allowed;
        }, self::ATTEMPTS);
    }
}
