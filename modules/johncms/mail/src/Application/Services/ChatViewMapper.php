<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Services;

use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Application\DTO\ChatMessageDTO;
use Johncms\Modules\Mail\Application\DTO\ChatPeerDTO;
use Johncms\Modules\Mail\Application\DTO\DialogItemDTO;
use Johncms\Modules\Mail\Domain\DTO\DialogMessageDTO;
use Johncms\Modules\Mail\Domain\DTO\DialogSummaryDTO;
use Johncms\Modules\Mail\Domain\DTO\RecipientDTO;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Utils\DateFormatterInterface;

/** Turns stored conversations into what the chat shows to the current user. */
final readonly class ChatViewMapper
{
    /** A user seen within this many seconds counts as online, as everywhere on the site. */
    private const int ONLINE_WINDOW = 300;

    private const int PREVIEW_LENGTH = 100;

    public function __construct(
        private ContentRendererInterface $content,
        private DateFormatterInterface $dates,
        private FileStore $files,
        private StaffTitles $staffTitles,
    ) {
    }

    public function peer(RecipientDTO $user, int $now): ChatPeerDTO
    {
        return new ChatPeerDTO(
            id: $user->id,
            name: $user->name,
            online: $this->isOnline($user->lastSeen, $now),
            lastSeen: $user->lastSeen > 0 ? $this->dates->format($user->lastSeen) : '',
        );
    }

    /**
     * @param list<DialogSummaryDTO> $dialogs
     * @return list<DialogItemDTO>
     */
    public function dialogs(array $dialogs, int $userId, int $now): array
    {
        return array_map(fn (DialogSummaryDTO $dialog): DialogItemDTO => new DialogItemDTO(
            peerId: $dialog->peerId,
            peerName: $dialog->peerName,
            online: $this->isOnline($dialog->peerLastSeen, $now),
            date: $this->dates->format($dialog->lastMessage->sentAt),
            preview: $dialog->lastMessage->isDeleted() ? '' : $this->preview($dialog->lastMessage->text),
            deleted: $dialog->lastMessage->isDeleted(),
            mine: $dialog->lastMessage->authorId === $userId,
            read: $dialog->peerReadId >= $dialog->lastMessage->id,
            unread: $dialog->unread,
        ), $dialogs);
    }

    /**
     * @param list<DialogMessageDTO> $messages
     * @return list<ChatMessageDTO>
     */
    public function messages(array $messages, int $userId, int $peerReadId, int $now): array
    {
        $fileIds = [];
        foreach ($messages as $message) {
            if (! $message->isDeleted() && $message->fileId !== null) {
                $fileIds[] = $message->fileId;
            }
        }
        $files = array_column($this->files->getByIds($fileIds), null, 'id');

        $staff = [];

        return array_map(function (DialogMessageDTO $message) use ($userId, $peerReadId, $now, $files, &$staff): ChatMessageDTO {
            $mine = $message->authorId === $userId;
            $body = null;
            if (! $message->isDeleted()) {
                $staff[$message->authorId] ??= $this->staffTitles->isStaff($message->authorId);
                $body = $this->content->render($message->text, new ContentContext(adminSmilies: $staff[$message->authorId]));
            }

            return new ChatMessageDTO(
                id: $message->id,
                mine: $mine,
                text: $message->text,
                body: $body,
                date: $this->dates->format($message->sentAt),
                edited: $message->editedAt !== null,
                deleted: $message->isDeleted(),
                read: $mine && $peerReadId >= $message->id,
                canChange: MessagePolicy::canChange($message, $userId, $now),
                file: $message->isDeleted() || $message->fileId === null ? null : ($files[$message->fileId] ?? null),
            );
        }, $messages);
    }

    private function preview(string $html): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));

        return mb_strimwidth($text, 0, self::PREVIEW_LENGTH, '…');
    }

    private function isOnline(int $lastSeen, int $now): bool
    {
        return $lastSeen > $now - self::ONLINE_WINDOW;
    }
}
