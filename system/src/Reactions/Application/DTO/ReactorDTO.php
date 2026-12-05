<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application\DTO;

/** A member who put a reaction. */
final readonly class ReactorDTO
{
    /**
     * @param string      $name       Empty when the account is gone.
     * @param string|null $profileUrl Null when the account is gone or the visitor may not open profiles.
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $profileUrl,
    ) {
    }
}
