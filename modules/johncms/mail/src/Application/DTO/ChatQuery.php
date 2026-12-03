<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

/** Which part of the chat to show. */
final readonly class ChatQuery
{
    public function __construct(
        /** The other participant; 0 for the list of conversations alone. */
        public int $peerId = 0,
        /** Messages before this one; 0 for none. */
        public int $before = 0,
        /** Messages from this one on; -1 for the latest page, 0 to start at the first unread. */
        public int $from = 0,
        /** Page of the list of conversations. */
        public int $page = 1,
        /** Whether showing the messages counts as reading them. */
        public bool $markRead = false,
        /** How many messages at most; the page size unless the client holds more of them. */
        public int $limit = 0,
    ) {
    }
}
