<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
use Johncms\Files\FileStore;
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
        $older = $messages !== [] && ($from > 0 || $extra !== null) ? (int) $messages[0]['id'] : null;
        $newer = $from > 0 && $extra !== null ? (int) $extra['id'] : null;
        if ($before > 0) {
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

        foreach ($messages as &$message) {
            $message['file'] = $message['deleted_at'] === null ? ($files[(int) $message['file_id']] ?? null) : null;
            $message['mine'] = (int) $message['author_id'] === $userId;
            $message['can_edit'] = $message['mine'] && $message['deleted_at'] === null && time() < (int) $message['sent_at'] + 86400;
            $message['read'] = $message['mine'] && (int) $message['peer_read_id'] >= (int) $message['id'];
            $message['date'] = $this->dates->format((int) $message['sent_at']);
            $message['body'] = $message['deleted_at'] === null
                ? $this->content->render((string) $message['text'], new ContentContext())
                : null;
        }
        unset($message);

        $dialogs = $this->dialogs->listFor($userId, $page);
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
            'messages' => $messages,
            'older'    => $older,
            'newer'    => $newer,
            'last_incoming' => $lastIncoming,
            'from' => $from,
            'latest' => $peer === null ? null : $this->dialogs->latestVisible($userId, $peer->id),
        ];
    }
}
