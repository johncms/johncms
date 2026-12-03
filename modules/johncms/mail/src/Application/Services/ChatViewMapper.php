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

    /** Messages of one author closer than this, in seconds, are shown as one group. */
    private const int GROUP_GAP = 600;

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
            date: $this->listDate($dialog->lastMessage->sentAt, $now),
            preview: $dialog->lastMessage->isDeleted() ? '' : $this->preview($dialog->lastMessage->text),
            deleted: $dialog->lastMessage->isDeleted(),
            attachment: $dialog->lastMessage->fileId !== null,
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
        $days = array_map(fn (DialogMessageDTO $message): string => $this->dayLabel($message->sentAt, $now), $messages);

        return array_map(function (DialogMessageDTO $message, int $index) use ($messages, $days, $userId, $peerReadId, $now, $files, &$staff): ChatMessageDTO {
            $previous = $messages[$index - 1] ?? null;
            $next = $messages[$index + 1] ?? null;
            $dayStart = $previous === null || $days[$index - 1] !== $days[$index];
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
                time: $this->dates->time($message->sentAt),
                day: $days[$index],
                dayStart: $dayStart,
                groupStart: $dayStart || ! $this->sameGroup($previous, $message),
                groupEnd: $next === null || $days[$index + 1] !== $days[$index] || ! $this->sameGroup($message, $next),
                edited: $message->editedAt !== null,
                deleted: $message->isDeleted(),
                read: $mine && $peerReadId >= $message->id,
                canChange: MessagePolicy::canChange($message, $userId, $now),
                file: $message->isDeleted() || $message->fileId === null ? null : ($files[$message->fileId] ?? null),
            );
        }, $messages, array_keys($messages));
    }

    private function preview(string $html): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));

        return mb_strimwidth($text, 0, self::PREVIEW_LENGTH, '…');
    }

    private function sameGroup(DialogMessageDTO $earlier, DialogMessageDTO $later): bool
    {
        return $earlier->authorId === $later->authorId && $later->sentAt - $earlier->sentAt < self::GROUP_GAP;
    }

    /** Today, yesterday, or the date. */
    private function dayLabel(int $timestamp, int $now): string
    {
        $day = $this->dates->day($timestamp);

        return match ($day) {
            $this->dates->day($now)         => __('Today'),
            $this->dates->day($now - 86400) => __('Yesterday'),
            default                         => $day,
        };
    }

    /** The time of a message sent today, the day of an older one. */
    private function listDate(int $timestamp, int $now): string
    {
        return $this->dates->day($timestamp) === $this->dates->day($now)
            ? $this->dates->time($timestamp)
            : $this->dayLabel($timestamp, $now);
    }

    private function isOnline(int $lastSeen, int $now): bool
    {
        return $lastSeen > $now - self::ONLINE_WINDOW;
    }
}
