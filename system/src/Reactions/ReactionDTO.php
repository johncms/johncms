<?php

declare(strict_types=1);

namespace Johncms\Reactions;

/**
 * A reaction that may be put: the code of the smiley it is stored by and its picture.
 */
final readonly class ReactionDTO
{
    /**
     * @param string $code    The code of the smiley, `:lol:`; what a vote stores.
     * @param string $picture Address of the picture from the root of the site.
     * @param string $title   The name shown with the picture: the code without its colons.
     * @param string $still   Address of the picture without the motion, the same one when there is none.
     */
    public function __construct(
        public string $code,
        public string $picture,
        public string $title,
        public string $still,
    ) {
    }
}
