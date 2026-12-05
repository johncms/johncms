<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * One smiley as the editor inserts it: the code in Latin letters, the picture as a path from the
 * root of the site, and the other spellings of the code that draw the same picture.
 */
final readonly class SmileyDTO
{
    /**
     * @param list<string> $aliases
     */
    public function __construct(
        public string $code,
        public string $path,
        public array $aliases = [],
    ) {
    }
}
