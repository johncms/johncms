<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Files\FileStore;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\System\Users\UserMailCleanupInterface;

final readonly class CleanupUserChatsUseCase implements UserMailCleanupInterface
{
    public function __construct(
        private DialogRepositoryInterface $dialogs,
        private FileStore $files,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function removeMail(int $userId): void
    {
        $this->transactions->run(function () use ($userId): void {
            $files = $this->dialogs->removeFor($userId);
            $this->transactions->afterCommit(fn () => $this->files->deleteMany($files));
        });
    }
}
