<?php

declare(strict_types=1);

namespace Johncms\RateLimit\Domain;

interface RateLimitRepositoryInterface
{
    /**
     * The counter of the key, created empty when there is none, its row locked until the
     * transaction ends.
     */
    public function lockCounter(string $key): RateLimitCounter;

    public function save(RateLimitCounter $counter): void;
}
