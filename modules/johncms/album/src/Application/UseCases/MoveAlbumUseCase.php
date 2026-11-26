<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class MoveAlbumUseCase
{
    public function __construct(
        private AlbumRepositoryInterface $albumRepository,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function moveUp(Album $album): void
    {
        $this->move($album, -1);
    }

    public function moveDown(Album $album): void
    {
        $this->move($album, 1);
    }

    private function move(Album $album, int $direction): void
    {
        $this->transactions->run(function () use ($album, $direction): void {
            if (! $this->albumRepository->lockOwner($album->user_id)) {
                return;
            }
            $albums = $this->albumRepository->getUserAlbums($album->user_id, null)->values()->all();
            $index = array_search($album->id, array_map(static fn (Album $item): int => $item->id, $albums), true);
            if ($index === false || ! isset($albums[$index + $direction])) {
                return;
            }

            [$albums[$index], $albums[$index + $direction]] = [$albums[$index + $direction], $albums[$index]];
            foreach ($albums as $position => $item) {
                if ($item->sort !== $position + 1) {
                    $this->albumRepository->setSort($item, $position + 1);
                }
            }
        });
    }
}
