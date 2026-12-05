<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\DTO;

use Johncms\Reactions\ReactionDTO;

/** A page of the members who put one reaction on an object, the latest first. */
final readonly class ReactorPageDTO
{
    /**
     * @param list<ReactorDTO> $reactors
     * @param int|null         $nextPage Null on the last page.
     */
    public function __construct(
        public ReactionDTO $reaction,
        public array $reactors,
        public int $total,
        public ?int $nextPage,
    ) {
    }
}
