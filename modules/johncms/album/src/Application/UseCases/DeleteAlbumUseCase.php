<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class DeleteAlbumUseCase
{
    public function __construct(
        private AlbumRepositoryInterface $albums,
        private DeletePhotoUseCase $deletePhotos,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(Album $album): void
    {
        $this->transactions->run(function () use ($album): void {
            $locked = $this->albums->lockById($album->id);
            if ($locked === null) {
                return;
            }

            $this->deletePhotos->forAlbum($locked->id);
            $this->albums->delete($locked);
        });
    }
}
