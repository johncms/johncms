<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

use Johncms\Files\StoredFileDTO;
use Twig\Markup;

/** A message as the current user sees it. */
final readonly class ChatMessageDTO
{
    public function __construct(
        public int $id,
        public bool $mine,
        /** The stored markup, for the editor. */
        public string $text,
        /** The rendered text; null when the message was deleted. */
        public ?Markup $body,
        /** Date and time, for the title of the time. */
        public string $date,
        /** The time of day alone, shown in the bubble. */
        public string $time,
        /** The day it was sent: today, yesterday or the date. */
        public string $day,
        /** The first message of its day among those shown. */
        public bool $dayStart,
        /** The first of the messages one participant sent in a row. */
        public bool $groupStart,
        /** The last of the messages one participant sent in a row. */
        public bool $groupEnd,
        public bool $edited,
        public bool $deleted,
        /** Whether the other participant has read a message of the current user. */
        public bool $read,
        /** Whether the current user may still edit it or delete it for both. */
        public bool $canChange,
        public ?StoredFileDTO $file,
    ) {
    }

    /** An incoming message that counts towards the unread ones. */
    public function isIncoming(): bool
    {
        return ! $this->mine && ! $this->deleted;
    }
}
