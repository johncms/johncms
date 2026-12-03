<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\CurrentUser;
use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Users\User;
use Johncms\Utils\DateFormatterInterface;

final readonly class GetChatUseCase
{
    public function __construct(
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private ContentRendererInterface $content,
        private DateFormatterInterface $dates,
        private FileStore $files,
        private StaffTitles $staffTitles,
    ) {
    }

    public function markSeen(int $peerId, int $messageId): void
    {
        $userId = $this->currentUser->id();
        $dialogId = $this->dialogs->dialogIdFor($userId, $peerId);
        if ($dialogId !== null) {
            $this->dialogs->markRead($dialogId, $userId, $messageId);
        }
    }

    /** Changes whenever anything the current user sees in their conversations changes. */
    public function changesCursor(): string
    {
        return $this->dialogs->changesCursor($this->currentUser->id());
    }

    public function latestIncoming(int $peerId): ?int
    {
        return $this->dialogs->latestIncoming($this->currentUser->id(), $peerId);
    }

    /** @return list<array{id: int, name: string}> */
    public function findRecipients(string $search): array
    {
        if (trim($search) === '') {
            return [];
        }

        $prefix = strtr(mb_substr(trim($search), 0, 50), ['!' => '!!', '%' => '!%', '_' => '!_']);

        return User::query()->where('id', '!=', $this->currentUser->id())
            ->whereRaw("name LIKE ? ESCAPE '!'", [$prefix . '%'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'name'])
            ->map(static fn (object $user): array => ['id' => (int) $user->id, 'name' => (string) $user->name])
            ->all();
    }

    /** @return array<string, mixed> */
    public function execute(int $peerId, int $before, int $from, int $page): array
    {
        $userId = $this->currentUser->id();
        $peer = $peerId > 0 && $peerId !== $userId ? User::query()->find($peerId) : null;
        if ($peer !== null && $before === 0 && $from === 0) {
            $from = $this->dialogs->firstUnread($userId, $peer->id) ?? 0;
        }
        $rows = $peer === null ? [] : $this->dialogs->history($userId, $peer->id, $before, max(0, $from));
        $extra = count($rows) > 30 ? array_pop($rows) : null;
        $messages = $from > 0 ? $rows : array_reverse($rows);
        $range = $peer === null ? ['first' => null, 'last' => null] : $this->dialogs->visibleRange($userId, $peer->id);
        $firstId = $messages === [] ? null : (int) $messages[0]['id'];
        $older = $firstId !== null && $range['first'] < $firstId ? $firstId : null;
        $newer = $from > 0 && $extra !== null ? (int) $extra['id'] : null;
        if ($newer === null && $before > 0 && $range['last'] >= $before) {
            $newer = $before;
        }

        $lastIncoming = null;
        foreach (array_reverse($messages) as $row) {
            if ((int) $row['author_id'] !== $userId && $row['deleted_at'] === null) {
                $lastIncoming = (int) $row['id'];
                break;
            }
        }

        $fileIds = [];
        foreach ($messages as $message) {
            if ($message['deleted_at'] === null && $message['file_id'] !== null) {
                $fileIds[] = (int) $message['file_id'];
            }
        }
        $files = array_column($this->files->getByIds($fileIds), null, 'id');

        $adminSmilies = [];
        foreach ($messages as &$message) {
            $authorId = (int) $message['author_id'];
            $message['file'] = $message['deleted_at'] === null ? ($files[(int) $message['file_id']] ?? null) : null;
            $message['mine'] = $authorId === $userId;
            $message['can_edit'] = $message['mine'] && $message['deleted_at'] === null && MessagePolicy::canChange((int) $message['sent_at'], time());
            $message['read'] = $message['mine'] && (int) $message['peer_read_id'] >= (int) $message['id'];
            $message['date'] = $this->dates->format((int) $message['sent_at']);
            $message['body'] = $message['deleted_at'] === null
                ? $this->content->render(
                    (string) $message['text'],
                    new ContentContext(adminSmilies: $adminSmilies[$authorId] ??= $this->staffTitles->isStaff($authorId)),
                )
                : null;
        }
        unset($message);

        $dialogs = $this->dialogs->listFor($userId, $page);
        $hasNextPage = count($dialogs) > 30;
        if ($hasNextPage) {
            array_pop($dialogs);
        }
        foreach ($dialogs as &$dialog) {
            $dialog['date'] = $this->dates->format((int) $dialog['sent_at']);
            $dialog['preview'] = $dialog['deleted_at'] === null
                ? mb_strimwidth(trim(strip_tags((string) $dialog['text'])), 0, 100, '…')
                : '';
        }
        unset($dialog);

        return [
            'peer'     => $peer,
            'dialogs'  => $dialogs,
            'has_next_page' => $hasNextPage,
            'messages' => $messages,
            'older'    => $older,
            'newer'    => $newer,
            'last_incoming' => $lastIncoming,
            'from' => $from,
            'latest' => $range['last'],
        ];
    }
}
