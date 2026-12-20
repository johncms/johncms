<?php

declare(strict_types=1);

namespace Johncms\System\i18n\Coverage;

final class CoveragePercent
{
    /**
     * Rounded down: a language that lacks one string out of thousands is not at 100%.
     */
    public static function of(int $translated, int $total): int
    {
        return $total === 0 ? 100 : intdiv($translated * 100, $total);
    }
}
