<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\DTO;

use Johncms\Reactions\ReactionDTO;

/** One reaction under an object: the smiley, how many put it, and whether the visitor is one of them. */
final readonly class ReactionChipDTO
{
    /**
     * @param list<int> $faces The members whose avatars stand for the number, the earliest first;
     *                         empty when the object holds too many reactions for faces.
     */
    public function __construct(
        public ReactionDTO $reaction,
        public int $count,
        public bool $mine,
        public array $faces = [],
    ) {
    }
}
