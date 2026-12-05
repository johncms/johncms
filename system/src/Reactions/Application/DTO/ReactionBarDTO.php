<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\DTO;

/**
 * The reactions under an object as the visitor sees them, drawn by
 * `@theme/components/reactions/bar.twig`.
 */
final readonly class ReactionBarDTO
{
    /**
     * @param list<ReactionChipDTO> $chips     The most put first; the order of the picker among equals.
     * @param int                   $visible   Chips shown before the rest fold into "+N".
     * @param bool                  $canReact  Whether the visitor may put or take back a reaction here now.
     * @param bool                  $full      The object holds as many kinds as it may: only those may be joined.
     * @param string                $url       Address the reactions of the object are sent to.
     */
    public function __construct(
        public string $subjectType,
        public int $subjectId,
        public array $chips,
        public int $visible,
        public bool $canReact,
        public bool $full,
        public string $url,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->chips === [];
    }
}
