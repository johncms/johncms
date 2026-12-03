<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

use Johncms\Modules\Mail\Domain\DTO\DialogMessageDTO;
use Johncms\Modules\Mail\Domain\DTO\DialogSummaryDTO;

/**
 * Conversations between two users. "Visible" always means visible to the given participant: after
 * the history they cleared and without the messages they hid.
 */
interface DialogRepositoryInterface
{
    public function findDialogId(int $userId, int $peerId): ?int;

    /**
     * The conversations of the user, the most recent first.
     *
     * @return list<DialogSummaryDTO>
     */
    public function getList(int $userId, int $offset, int $limit): array;

    /**
     * Visible messages before $before (newest first), or from $from on (oldest first).
     *
     * @return list<DialogMessageDTO>
     */
    public function getHistory(int $dialogId, int $userId, int $before, int $from, int $limit): array;

    /** @return array{first: ?int, last: ?int} */
    public function visibleRange(int $dialogId, int $userId): array;

    /** The latest visible incoming message that is not deleted. */
    public function latestIncoming(int $dialogId, int $userId): ?int;

    /** The first visible incoming message after the read boundary of the user. */
    public function firstUnread(int $dialogId, int $userId): ?int;

    /** The last message the participant has read, null when nothing. */
    public function readBoundary(int $dialogId, int $userId): ?int;

    public function findVisibleMessage(int $dialogId, int $userId, int $messageId): ?DialogMessageDTO;

    /** Appends a message, creating the conversation on the first one; returns its id. */
    public function append(int $authorId, int $recipientId, string $text, int $sentAt, ?int $fileId = null): int;

    /** Moves the read boundary forward to a visible incoming message; never back. */
    public function markRead(int $dialogId, int $userId, int $messageId): void;

    /** Locks the conversation against concurrent writes until the current transaction ends. */
    public function lock(int $dialogId): void;

    public function updateText(int $dialogId, int $messageId, string $text, int $editedAt): void;

    public function markDeleted(int $dialogId, int $messageId, int $deletedAt): void;

    public function hide(int $dialogId, int $userId, int $messageId): void;

    /** Hides the whole current history from the participant. */
    public function clear(int $dialogId, int $userId): void;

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

    /**
     * Removes every conversation of the user; returns the files of their messages.
     *
     * @return list<int>
     */
    public function removeFor(int $userId): array;
}
