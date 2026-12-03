<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Application\DTO\FileItemDTO;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;

final readonly class GetAttachedFilesUseCase
{
    public function __construct(
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private FileStore $files,
    ) {
    }

    public function count(): int
    {
        return $this->dialogs->counts($this->currentUser->id())['files'];
    }

    /** @return list<FileItemDTO> */
    public function getPage(int $limit, int $offset): array
    {
        $rows = $this->dialogs->attachments($this->currentUser->id(), $limit, $offset);
        $files = array_column($this->files->getByIds(array_column($rows, 'file_id')), null, 'id');
        $items = [];
        foreach ($rows as $row) {
            $file = $files[(int) $row['file_id']] ?? null;
            if ($file === null) {
                continue;
            }

            $items[] = new FileItemDTO(
                messageId: (int) $row['id'],
                authorId: (int) $row['author_id'],
                authorName: (string) $row['name'],
                peerId: (int) $row['peer_id'],
                peerName: (string) $row['peer_name'],
                fileName: $file->name,
                fileSize: $file->size,
                downloadCount: (int) $row['download_count'],
            );
        }

        return $items;
    }
}
