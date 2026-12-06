<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Johncms\RateLimit\RateLimiter;

/**
 * Counts the notifications an author's mentions caused in the current hour.
 */
final readonly class MentionRateLimiter
{
    private const string PREFIX = 'mentions.sent.';
    private const int WINDOW = 3600;

    public function __construct(private RateLimiter $limiter)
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

        return $this->limiter->take(key: self::PREFIX . $authorId, wanted: $wanted, limit: $perHour, window: self::WINDOW);
    }
}
