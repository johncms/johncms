<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Application\DTO\ChatPageDTO;
use Johncms\Modules\Mail\Application\DTO\ChatQuery;
use Johncms\Modules\Mail\Application\DTO\ChatMessageDTO;
use Johncms\Modules\Mail\Application\Services\ChatViewMapper;
use Johncms\Modules\Mail\Domain\DTO\RecipientDTO;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\RecipientRepositoryInterface;

final readonly class GetChatUseCase
{
    /** Conversations on a page of the list, and messages loaded at once. */
    public const int PAGE_SIZE = 30;

    /** The most messages one request shows. */
    public const int MAX_MESSAGES = 300;

    private const int SEARCH_LIMIT = 20;

    public function __construct(
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private RecipientRepositoryInterface $recipients,
        private ChatViewMapper $mapper,
        private BlocklistRepositoryInterface $blocklist,
    ) {
    }

    /** Returns null when the other participant does not exist. */
    public function execute(ChatQuery $query): ?ChatPageDTO
    {
        $userId = $this->currentUser->id();
        $now = time();
        $peer = null;
        $messages = [];
        $older = $newer = $firstUnread = $latest = null;
        $from = 0;

        if ($query->peerId > 0) {
            $peer = $query->peerId === $userId ? null : $this->recipients->find($query->peerId);
            if ($peer === null) {
                return null;
            }

            $dialogId = $this->dialogs->findDialogId($userId, $peer->id);
            if ($dialogId !== null) {
                [$messages, $older, $newer, $firstUnread, $latest, $from] = $this->history($dialogId, $userId, $peer->id, $query, $now);
            }
        }

        if ($query->markRead && isset($dialogId)) {
            $lastIncoming = ChatPageDTO::lastIncomingOf($messages);
            if ($lastIncoming !== null) {
                $this->dialogs->markRead($dialogId, $userId, $lastIncoming);
            }
        }

        // The list is read after marking, so the open conversation shows no unread messages.
        $rows = $this->dialogs->getList($userId, ($query->page - 1) * self::PAGE_SIZE, self::PAGE_SIZE + 1);

        return new ChatPageDTO(
            peer: $peer === null ? null : $this->mapper->peer($peer, $now),
            dialogs: $this->mapper->dialogs(array_slice($rows, 0, self::PAGE_SIZE), $userId, $now),
            page: $query->page,
            hasNextPage: count($rows) > self::PAGE_SIZE,
            messages: $messages,
            older: $older,
            newer: $newer,
            firstUnread: $firstUnread,
            latest: $latest,
            from: $from,
            blockedByMe: $peer !== null && $this->blocklist->isBlocked($userId, $peer->id),
            blockedMe: $peer !== null && $this->blocklist->isBlocked($peer->id, $userId),
        );
    }

    public function markSeen(int $peerId, int $messageId): void
    {
        $userId = $this->currentUser->id();
        $dialogId = $this->dialogs->findDialogId($userId, $peerId);
        if ($dialogId !== null) {
            $this->dialogs->markRead($dialogId, $userId, $messageId);
        }
    }

    /** Marks the whole conversation read, up to its latest incoming message. */
    public function markAllSeen(int $peerId): void
    {
        $userId = $this->currentUser->id();
        $dialogId = $this->dialogs->findDialogId($userId, $peerId);
        $latest = $dialogId === null ? null : $this->dialogs->latestIncoming($dialogId, $userId);
        if ($latest !== null) {
            $this->dialogs->markRead($dialogId, $userId, $latest);
        }
    }

    /** Changes whenever anything the current user sees in their conversations changes. */
    public function changesCursor(): string
    {
        return $this->dialogs->changesCursor($this->currentUser->id());
    }

    /** @return list<RecipientDTO> */
    public function findRecipients(string $search): array
    {
        $prefix = trim($search);

        return $prefix === '' ? [] : $this->recipients->search($prefix, $this->currentUser->id(), self::SEARCH_LIMIT);
    }

    /**
     * @return array{0: list<ChatMessageDTO>, 1: ?int, 2: ?int, 3: ?int, 4: ?int, 5: int}
     */
    private function history(int $dialogId, int $userId, int $peerId, ChatQuery $query, int $now): array
    {
        $firstUnread = $this->dialogs->firstUnread($dialogId, $userId);
        $from = $query->from;
        if ($from === 0 && $query->before === 0) {
            $from = $firstUnread ?? 0;
        }
        $from = max(0, $from);

        $limit = max(self::PAGE_SIZE, min(self::MAX_MESSAGES, $query->limit));
        $rows = $this->dialogs->getHistory($dialogId, $userId, $query->before, $from, $limit + 1);
        $extra = count($rows) > $limit ? array_pop($rows) : null;
        $rows = $from > 0 ? $rows : array_reverse($rows);
        $range = $this->dialogs->visibleRange($dialogId, $userId);

        $firstId = $rows === [] ? null : $rows[0]->id;
        $older = $firstId !== null && $range['first'] < $firstId ? $firstId : null;
        $newer = $from > 0 && $extra !== null ? $extra->id : null;
        if ($newer === null && $query->before > 0 && $range['last'] >= $query->before) {
            $newer = $query->before;
        }

        $peerReadId = $this->dialogs->readBoundary($dialogId, $peerId) ?? 0;
        $messages = $this->mapper->messages($rows, $userId, $peerReadId, $now);

        return [$messages, $older, $newer, $firstUnread, $range['last'], $from];
    }
}
