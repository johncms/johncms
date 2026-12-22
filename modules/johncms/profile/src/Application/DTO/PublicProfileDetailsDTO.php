<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

use Twig\Markup;

/**
 * What a member agreed to tell guests about themselves. An empty value was never filled in.
 */
final readonly class PublicProfileDetailsDTO
{
    public function __construct(
        public string $gender,
        public string $city,
        /** The day alone: the hour would let a stranger follow the habits of the member. */
        public string $lastVisit,
        public ?Markup $about,
    ) {
    }
}
