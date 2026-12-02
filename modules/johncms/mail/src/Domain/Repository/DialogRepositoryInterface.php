<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

interface DialogRepositoryInterface
{
    /** @return list<array<string, mixed>> */
    public function listFor(int $userId, int $page): array;

    /** @return list<array<string, mixed>> */
    public function history(int $userId, int $peerId, int $before, int $from): array;

    public function firstUnread(int $userId, int $peerId): ?int;

    public function append(int $authorId, int $recipientId, string $text, int $sentAt, ?int $fileId = null): int;

    public function markRead(int $dialogId, int $userId, int $messageId): void;

    public function attachmentId(int $userId, int $messageId): ?int;

    public function countDownload(int $messageId): void;

    public function dialogIdFor(int $userId, int $peerId): ?int;

    public function hide(int $userId, int $peerId, int $messageId): bool;

    public function edit(int $userId, int $peerId, int $messageId, string $text): bool;

    public function deleteForEveryone(int $userId, int $peerId, int $messageId): bool;

    public function clear(int $dialogId, int $userId): void;
}
