<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

/** The limits of the mentions as the form sent them; 0 turns a limit off. */
final readonly class MentionSettingsDTO
{
    public function __construct(
        public int $maxPerText,
        public int $perHour,
        public int $minAccountAgeHours,
    ) {
    }
}
