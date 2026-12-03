<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

/** The other participant of the open conversation. */
final readonly class ChatPeerDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $online,
        public string $lastSeen,
    ) {
    }
}
