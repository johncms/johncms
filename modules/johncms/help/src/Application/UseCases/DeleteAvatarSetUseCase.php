<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;

/**
 * Deletes a set with its pictures. The members who picked one of them keep their copy.
 */
final readonly class DeleteAvatarSetUseCase
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(AvatarSet $set): void
    {
        $this->transactions->run(function () use ($set): void {
            $paths = $this->catalog->getAvatars($set->id)->map(static fn (Avatar $avatar): string => $avatar->path)->all();
            $this->catalog->deleteSet($set->id);
            $this->transactions->afterCommit(fn () => $this->files->delete($paths));
        });
    }
}
