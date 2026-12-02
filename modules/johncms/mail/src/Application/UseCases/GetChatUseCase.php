<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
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
    ) {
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

        foreach (array_reverse($messages) as $row) {
            if ((int) $row['author_id'] !== $userId && $row['deleted_at'] === null) {
                $this->dialogs->markRead((int) $row['dialog_id'], $userId, (int) $row['id']);
                break;
            }
        }

        foreach ($messages as &$message) {
            $message['mine'] = (int) $message['author_id'] === $userId;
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
        ];
    }
}
