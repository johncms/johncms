<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * A tab of the picker of the editor: a set of the site, or the one a member picked.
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
