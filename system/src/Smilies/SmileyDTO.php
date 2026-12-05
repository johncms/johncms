<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * One smiley as the editor inserts it: the code in Latin letters and the picture as a path from
 * the root of the site.
 */
final readonly class SmileyDTO
{
    public function __construct(
        public string $code,
        public string $path,
    ) {
    }
}
