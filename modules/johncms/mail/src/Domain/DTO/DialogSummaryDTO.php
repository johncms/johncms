<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\DTO;

/** A conversation in the list of one participant: who it is with and its latest visible message. */
final readonly class DialogSummaryDTO
{
    public function __construct(
        public int $peerId,
        public string $peerName,
        public int $peerLastSeen,
        public DialogMessageDTO $lastMessage,
        public int $unread,
        public int $peerReadId,
    ) {
    }
}
