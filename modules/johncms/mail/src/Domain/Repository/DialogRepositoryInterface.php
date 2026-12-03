<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

interface DialogRepositoryInterface
{
    /** @return list<array<string, mixed>> */
    public function listFor(int $userId, int $page): array;

    /** @return list<array<string, mixed>> */
    public function history(int $userId, int $peerId, int $before, int $from): array;

    /** @return array{first: ?int, last: ?int} */
    public function visibleRange(int $userId, int $peerId): array;

    public function latestIncoming(int $userId, int $peerId): ?int;

    public function firstUnread(int $userId, int $peerId): ?int;

    public function append(int $authorId, int $recipientId, string $text, int $sentAt, ?int $fileId = null): int;

    public function markRead(int $dialogId, int $userId, int $messageId): void;

    /** @return array{dialogs: int, unread: int, files: int} */
    public function counts(int $userId): array;

    /** Unread incoming messages across all conversations of the user. */
    public function unreadCount(int $userId): int;

    /** Changes whenever anything the user sees in their conversations changes. */
    public function changesCursor(int $userId): string;

    /** @return list<array<string, mixed>> */
    public function attachments(int $userId, int $limit, int $offset): array;

    public function visibleIdForLegacy(int $userId, int $legacyId): ?int;

    public function attachmentId(int $userId, int $messageId): ?int;

    public function countDownload(int $messageId): void;

    public function dialogIdFor(int $userId, int $peerId): ?int;

    public function hide(int $userId, int $peerId, int $messageId): bool;

    public function edit(int $userId, int $peerId, int $messageId, string $text): bool;

    public function deleteForEveryone(int $userId, int $peerId, int $messageId): bool;

    /** @return list<int> */
    public function removeFor(int $userId): array;

    public function clear(int $dialogId, int $userId): void;
}
