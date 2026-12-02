<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Illuminate\Support\Collection;
use Johncms\Auth\CurrentUser;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Application\DTO\FileItemDTO;
use Johncms\Modules\Mail\Application\DTO\FileListResultDTO;
use Johncms\Modules\Mail\Application\Services\MailFileService;
use Johncms\Modules\Mail\Domain\Models\MailMessage;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\MailMessageRepositoryInterface;

final readonly class GetAttachedFilesUseCase
{
    public function __construct(
        private MailMessageRepositoryInterface $mailMessageRepository,
        private MailFileService $mailFileService,
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private FileStore $files,
    ) {
    }

    public function count(): int
    {
        $userId = $this->currentUser->id();

        return (config('mail')['chat_enabled'] ?? false)
            ? $this->dialogs->counts($userId)['files']
            : $this->mailMessageRepository->countAttachedFiles($userId);
    }

    public function getPage(int $limit, int $offset): FileListResultDTO
    {
        if (config('mail')['chat_enabled'] ?? false) {
            return $this->getChatPage($limit, $offset);
        }

        $messages = $this->mailMessageRepository->getAttachedFiles($this->currentUser->id(), $limit, $offset);

        return new FileListResultDTO(
            items: $this->mapToDTO($messages),
            backUrl: '/profile/account',
        );
    }

    private function getChatPage(int $limit, int $offset): FileListResultDTO
    {
        $rows = $this->dialogs->attachments($this->currentUser->id(), $limit, $offset);
        $files = array_column($this->files->getByIds(array_column($rows, 'file_id')), null, 'id');
        $items = collect();
        foreach ($rows as $row) {
            $file = $files[(int) $row['file_id']] ?? null;
            if ($file !== null) {
                $items->push(new FileItemDTO(
                    messageId: (int) $row['id'],
                    userId: (int) $row['author_id'],
                    name: (string) $row['name'],
                    userIsOnline: false,
                    fileName: $file->name,
                    fileSize: $this->mailFileService->formatSize($file->size),
                    downloadCount: (int) $row['download_count'],
                    downloadUrl: '/mail/chat/attachment/' . $row['id'],
                    profileUrl: '/profile/' . $row['author_id'],
                ));
            }
        }

        return new FileListResultDTO(items: $items, backUrl: '/mail/chat');
    }

    /**
     * @param Collection<int, MailMessage> $messages
     * @return Collection<int, FileItemDTO>
     */
    private function mapToDTO(Collection $messages): Collection
    {
        $items = collect();

        foreach ($messages as $message) {
            if (! $message instanceof MailMessage) {
                continue;
            }

            $recipient = $message->recipient;

            $items->push(new FileItemDTO(
                messageId: $message->id,
                userId: $message->user_id,
                name: $recipient->name ?? '',
                userIsOnline: $recipient !== null && $recipient->lastdate >= (time() - 300),
                fileName: $message->file_name,
                fileSize: $this->mailFileService->formatSize($message->size),
                downloadCount: $message->count,
                downloadUrl: '/mail/load/' . $message->id,
                profileUrl: '/profile/' . $message->user_id,
            ));
        }

        return $items;
    }
}
