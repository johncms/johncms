<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Johncms\Modules\Forum\Application\Services\ForumAttachmentCleaner;
use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;

final readonly class DeletePostFileUseCase
{
    public function __construct(
        private ForumFileRepositoryInterface $fileRepository,
        private ForumAttachmentCleaner $attachments,
    ) {
    }

    public function execute(int $fileId, string $filename): void
    {
        $this->fileRepository->deleteById($fileId);

        $this->attachments->deleteUnused([$filename]);
    }
}
