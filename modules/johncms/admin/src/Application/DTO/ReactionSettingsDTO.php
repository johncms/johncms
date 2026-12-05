<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

/** The settings of the reactions as the form sent them. */
final readonly class ReactionSettingsDTO
{
    /**
     * @param list<string> $allowed The codes of the smilies, in the order of the picker.
     */
    public function __construct(
        public bool $enabled,
        public array $allowed,
        public int $maxKinds,
        public int $visibleChips,
    ) {
    }
}
