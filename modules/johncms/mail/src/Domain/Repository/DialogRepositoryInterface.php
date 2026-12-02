<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

interface DialogRepositoryInterface
{
    public function append(int $authorId, int $recipientId, string $text, int $sentAt, ?int $fileId = null): int;

    public function markRead(int $dialogId, int $userId, int $messageId): void;

    public function clear(int $dialogId, int $userId): void;
}
