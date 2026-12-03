<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

/** A row of the list of conversations. */
final readonly class DialogItemDTO
{
    public function __construct(
        public int $peerId,
        public string $peerName,
        public bool $online,
        /** When the latest message was sent: the time today, the day before. */
        public string $date,
        /** Plain text of the latest message, empty when it was deleted. */
        public string $preview,
        public bool $deleted,
        /** Whether the latest message carries a file. */
        public bool $attachment,
        /** Whether the latest message was written by the current user. */
        public bool $mine,
        /** Whether the other participant has read the latest message of the current user. */
        public bool $read,
        public int $unread,
    ) {
    }
}
