<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\DTO;

use Johncms\Reactions\Application\DTO\ReactionBarDTO;
use Twig\Markup;

final readonly class GuestbookEntryDTO
{
    /**
     * @param string $createdAtIso When it was written, ISO 8601 in UTC: the datetime attribute of its date.
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $isOnline,
        public string $createdAt,
        public string $createdAtIso,
        public string $updateAt,
        public int $editCount,
        public string $updatedBy,
        public Markup $text,
        public int $userId,
        public ?GuestbookEntryUserDTO $user,
        public ?GuestbookEntryMetaDTO $meta,
        public ?GuestbookEntryReplyDTO $replyTo = null,
        public ?ReactionBarDTO $reactions = null,
    ) {
    }
}
