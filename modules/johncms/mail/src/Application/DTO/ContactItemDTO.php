<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

/** A user in the contacts or in the blacklist of the current user. */
final readonly class ContactItemDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $online,
        /** When the user was added to the list, formatted. */
        public string $since,
    ) {
    }
}
