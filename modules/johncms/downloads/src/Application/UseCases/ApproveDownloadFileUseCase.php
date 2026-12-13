<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * Publishes one file of the queue of the moderators.
 */
final readonly class ApproveDownloadFileUseCase
{
    public function __construct(private DownloadFileRepositoryInterface $files)
    {
    }

    public function execute(int $id): ?string
    {
        return $this->files->approveAwaitingFile($id);
    }
}
