<?php

declare(strict_types=1);

namespace Johncms\Mentions;

/**
 * How far mentions may go, from the configuration (johncms.mentions). Zero switches a limit off.
 */
final readonly class MentionLimits
{
    private const int MAX_PER_TEXT = 5;
    private const int PER_HOUR = 30;
    private const int MIN_ACCOUNT_AGE_HOURS = 24;

    /** Different people one text may mention; more is refused with the form. */
    public function maxPerText(): int
    {
        return $this->value('max_per_text', self::MAX_PER_TEXT);
    }

    /** Notifications one author may cause in an hour; past it the text is kept, nobody is told. */
    public function perHour(): int
    {
        return $this->value('per_hour', self::PER_HOUR);
    }

    /** Hours an account has to exist before its mentions tell anybody. */
    public function minAccountAgeHours(): int
    {
        return $this->value('min_account_age_hours', self::MIN_ACCOUNT_AGE_HOURS);
    }

    private function value(string $key, int $default): int
    {
        $config = config('johncms.mentions', []);

        return max(0, (int) ($config[$key] ?? $default));
    }
}
