<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\DTO;

use Johncms\Reactions\ReactionDTO;

/** One reaction under an object: the smiley, how many put it, and whether the visitor is one of them. */
final readonly class ReactionChipDTO
{
    public function __construct(
        public ReactionDTO $reaction,
        public int $count,
        public bool $mine,
    ) {
    }
}
