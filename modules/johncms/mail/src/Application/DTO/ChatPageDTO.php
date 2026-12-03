<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

/** The list of conversations and, when one is open, a part of its history. */
final readonly class ChatPageDTO
{
    /**
     * @param list<DialogItemDTO> $dialogs
     * @param list<ChatMessageDTO> $messages oldest first
     */
    public function __construct(
        public ?ChatPeerDTO $peer,
        public array $dialogs,
        public int $page,
        public bool $hasNextPage,
        public array $messages,
        /** The first message shown, when there are older ones to load. */
        public ?int $older,
        /** The message after the last one shown, when there are newer ones to load. */
        public ?int $newer,
        /** The first incoming message the current user had not read when the page was built. */
        public ?int $firstUnread,
        /** The latest visible message of the conversation. */
        public ?int $latest,
        /** The message the history is shown from, 0 when it ends with the latest one. */
        public int $from = 0,
        /** The current user has the other participant in the blacklist. */
        public bool $blockedByMe = false,
        /** The other participant has the current user in the blacklist. */
        public bool $blockedMe = false,
    ) {
    }

    /** The latest incoming message shown, which the user has seen once the page is in front of them. */
    public function lastIncoming(): ?int
    {
        return self::lastIncomingOf($this->messages);
    }

    /** @param list<ChatMessageDTO> $messages */
    public static function lastIncomingOf(array $messages): ?int
    {
        foreach (array_reverse($messages) as $message) {
            if ($message->isIncoming()) {
                return $message->id;
            }
        }

        return null;
    }
}
