<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application;

use Johncms\RateLimit\RateLimiter;

/**
 * Counts the reactions a member put or took back in the current minute.
 */
final readonly class ReactionRateLimiter
{
    public const int PER_MINUTE = 60;

    private const string PREFIX = 'reactions.put.';
    private const int WINDOW = 60;

    public function __construct(private RateLimiter $limiter)
    {
    }

    /** Whether the member may react once more, counted as done when they may. */
    public function take(int $userId): bool
    {
        return $this->limiter->take(key: self::PREFIX . $userId, wanted: 1, limit: self::PER_MINUTE, window: self::WINDOW) === 1;
    }
}
