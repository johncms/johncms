<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\DTO;

/** A message of a conversation as it is stored. */
final readonly class DialogMessageDTO
{
    public function __construct(
        public int $id,
        public int $dialogId,
        public int $authorId,
        public string $text,
        public int $sentAt,
        public ?int $editedAt,
        public ?int $deletedAt,
        public ?int $fileId,
    ) {
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }
}
