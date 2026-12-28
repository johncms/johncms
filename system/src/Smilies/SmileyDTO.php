<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * One smiley as the editor inserts it: its main code, the address of the picture, and the other
 * codes that draw the same picture.
 */
final readonly class SmileyDTO
{
    /**
     * @param list<string> $aliases
     */
    public function __construct(
        public string $code,
        public string $url,
        public array $aliases = [],
    ) {
    }
}
