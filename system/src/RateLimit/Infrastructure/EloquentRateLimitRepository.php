<?php

declare(strict_types=1);

namespace Johncms\RateLimit\Infrastructure;

use Johncms\RateLimit\Domain\RateLimitCounter;
use Johncms\RateLimit\Domain\RateLimitRepositoryInterface;

final readonly class EloquentRateLimitRepository implements RateLimitRepositoryInterface
{
    public function lockCounter(string $key): RateLimitCounter
    {
        // Two first requests at once: one inserts the row, the other finds it.
        RateLimitCounter::query()->insertOrIgnore(['key' => $key, 'hits' => 0, 'until' => 0]);

        return RateLimitCounter::query()->where('key', $key)->lockForUpdate()->firstOrFail();
    }

    public function save(RateLimitCounter $counter): void
    {
        $counter->save();
    }
}
