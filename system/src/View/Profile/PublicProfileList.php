<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

/**
 * A titled list of links in the card of a member.
 */
final readonly class PublicProfileList
{
    /** @param non-empty-list<array{title: string, url: string, date: string}> $links */
    public function __construct(
        public string $title,
        public string $icon,
        public array $links,
    ) {
    }
}
