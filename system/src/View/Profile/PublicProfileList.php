<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

/**
 * A titled list of links in the card of a member.
 */
final readonly class PublicProfileList
{
    /**
     * @param non-empty-list<array{title: string, url: string, date: string, text?: string, image?: string, icon?: string}> $links
     *                       The text is the start of the work, as plain words. The image stands
     *                       before the title, and the icon when there is none.
     * @param string $allUrl A page with everything the list is the start of; empty when there is none.
     * @param int    $total  How much that page shows.
     */
    public function __construct(
        public string $title,
        public string $icon,
        public array $links,
        public string $allUrl = '',
        public int $total = 0,
    ) {
    }
}
