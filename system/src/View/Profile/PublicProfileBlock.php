<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

/**
 * What a module tells guests about a member: how much they wrote there and their latest works.
 */
final readonly class PublicProfileBlock
{
    /**
     * @param int $written How many texts of the member a guest may read here.
     * @param list<array{label: string, count: int}> $figures What stands under the nickname, the
     *                     label in the form the number asks for ("forum posts").
     * @param list<PublicProfileList> $lists
     * @param int $weight The lighter blocks come first: the forum is 10, the library 20, the downloads 30.
     */
    public function __construct(
        public int $written,
        public array $figures,
        public array $lists = [],
        public int $weight = 100,
    ) {
    }
}
