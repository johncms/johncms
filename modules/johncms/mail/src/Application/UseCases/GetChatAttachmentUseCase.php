<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Files\FileStore;
use Johncms\Files\StoredFileStream;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;

final readonly class GetChatAttachmentUseCase
{
    public function __construct(
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private FileStore $files,
    ) {
    }

    public function fromLegacy(int $legacyId): ?StoredFileStream
    {
        $id = $this->dialogs->visibleIdForLegacy($this->currentUser->id(), $legacyId);

        return $id === null ? null : $this->execute($id);
    }

    public function execute(int $messageId): ?StoredFileStream
    {
        $fileId = $this->dialogs->attachmentId($this->currentUser->id(), $messageId);
        $file = $fileId === null ? null : $this->files->openStream($fileId);
        if ($file !== null) {
            $this->dialogs->countDownload($messageId);
        }

        return $file;
    }
}
