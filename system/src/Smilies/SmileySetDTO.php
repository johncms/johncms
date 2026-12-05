<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * A tab of the picker of the editor: a folder of the smilies, or the set a member picked.
 */
final readonly class SmileySetDTO
{
    /**
     * @param list<SmileyDTO> $smilies
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $smilies,
    ) {
    }
}
