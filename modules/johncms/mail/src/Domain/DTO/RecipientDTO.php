<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\DTO;

/** A user a message can be addressed to. */
final readonly class RecipientDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public int $lastSeen,
    ) {
    }
}
