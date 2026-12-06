<?php

declare(strict_types=1);

namespace Tests\Functional\RateLimit;

use Johncms\RateLimit\Domain\RateLimitCounter;
use Johncms\RateLimit\RateLimiter;
use Tests\Functional\FunctionalTestCase;

/**
 * A key takes up to its limit in a window, the rest of what it wants is refused, and a window
 * that is over starts the count again.
 */
final class RateLimiterTest extends FunctionalTestCase
{
    public function testAKeyTakesUpToItsLimitInAWindow(): void
    {
        $limiter = $this->container()->get(RateLimiter::class);

        self::assertSame(3, $limiter->take(key: 'test.a', wanted: 3, limit: 5, window: 60));
        self::assertSame(2, $limiter->take(key: 'test.a', wanted: 3, limit: 5, window: 60));
        self::assertSame(0, $limiter->take(key: 'test.a', wanted: 1, limit: 5, window: 60));
        self::assertSame(1, $limiter->take(key: 'test.b', wanted: 1, limit: 5, window: 60), 'Another key counts on its own.');
    }

    public function testAWindowThatIsOverStartsTheCountAgain(): void
    {
        $limiter = $this->container()->get(RateLimiter::class);
        $limiter->take(key: 'test.a', wanted: 5, limit: 5, window: 60);

        RateLimitCounter::query()->where('key', 'test.a')->update(['until' => time() - 1]);

        self::assertSame(5, $limiter->take(key: 'test.a', wanted: 5, limit: 5, window: 60));
    }
}
