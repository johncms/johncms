<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * One smiley as the editor inserts it: its main code, the address of the picture, the other codes
 * that draw the same picture, and the address of the picture without the motion if there is one.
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
        public ?string $still = null,
    ) {
    }

    /** The picture for a place that shows many of them. */
    public function stillUrl(): string
    {
        return $this->still ?? $this->url;
    }
}
