<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * Publishes every file of the queue of the moderators at once.
 */
final readonly class ApproveAllDownloadFilesUseCase
{
    public function __construct(private DownloadFileRepositoryInterface $files)
    {
    }

    public function execute(): void
    {
        $this->files->approveAllAwaitingFiles();
    }
}
