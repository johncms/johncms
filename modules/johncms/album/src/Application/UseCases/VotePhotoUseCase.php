<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\VoteNotAllowedException;
use Johncms\Modules\Album\Domain\Enums\VoteType;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumVoteRepositoryInterface;

final readonly class VotePhotoUseCase
{
    public function __construct(
        private AlbumVoteRepositoryInterface $voteRepository,
        private AlbumPhotoRepositoryInterface $photoRepository,
        private CurrentUser $currentUser,
        private EnsureVoteAccessUseCase $access,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(AlbumPhoto $photo, VoteType $type): void
    {
        $this->transactions->run(function () use ($photo, $type): void {
            $photo = $this->photoRepository->lockById($photo->id);
            if ($photo === null) {
                throw new AlbumPhotoNotFoundException();
            }

            $this->access->execute($photo);
            if (! $this->voteRepository->addVote($this->currentUser->id(), $photo->id, $type->storedValue())) {
                throw new VoteNotAllowedException();
            }

            if ($type === VoteType::Plus) {
                $this->photoRepository->incrementVotePlus($photo->id);
            } else {
                $this->photoRepository->incrementVoteMinus($photo->id);
            }
        });
    }
}
