<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;

/**
 * Deletes pictures of the catalogue. The members who picked one of them keep their copy.
 */
final readonly class DeleteAvatarsUseCase
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /** @param Collection<int, Avatar> $avatars */
    public function execute(Collection $avatars): void
    {
        $this->transactions->run(function () use ($avatars): void {
            $this->catalog->deleteAvatars(array_values($avatars->map(static fn (Avatar $avatar): int => $avatar->id)->all()));
            $paths = $avatars->map(static fn (Avatar $avatar): string => $avatar->path)->all();
            $this->transactions->afterCommit(fn () => $this->files->delete($paths));
        });
    }
}
