<?php

declare(strict_types=1);

namespace Johncms\Users;

/** The birthday an account may name: a real date of the past in full, or nothing, which is three zeros. */
final readonly class Birthday
{
    public function __construct(
        public int $day,
        public int $month,
        public int $year,
    ) {
    }

    /** What is wrong with it, or null when it may be stored. */
    public function error(): ?string
    {
        if ($this->day === 0 && $this->month === 0 && $this->year === 0) {
            return null;
        }

        if ($this->day === 0 || $this->month === 0 || $this->year === 0) {
            return d__('system', 'Fill in the day, the month and the year, or leave all three empty');
        }

        $real = $this->year >= 1900
            && checkdate($this->month, $this->day, $this->year)
            && sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day) <= date('Y-m-d');

        return $real ? null : d__('system', 'There is no such date of birth');
    }
}
