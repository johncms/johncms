<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Application\DTO\FileItemDTO;
use Johncms\Modules\Mail\Application\DTO\FileListResultDTO;
use Johncms\Modules\Mail\Application\Services\MailFileService;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;

final readonly class GetAttachedFilesUseCase
{
    public function __construct(
        private MailFileService $mailFileService,
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private FileStore $files,
    ) {
    }

    public function count(): int
    {
        return $this->dialogs->counts($this->currentUser->id())['files'];
    }

    public function getPage(int $limit, int $offset): FileListResultDTO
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
                    downloadUrl: '/mail/attachment/' . $row['id'],
                    profileUrl: '/profile/' . $row['author_id'],
                ));
            }
        }

        return new FileListResultDTO(items: $items, backUrl: '/mail');
    }
}
