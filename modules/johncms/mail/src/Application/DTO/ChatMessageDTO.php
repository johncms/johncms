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
        public string $date,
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
