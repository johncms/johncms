<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\DTO\AlbumViewResultDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Application\Services\PhotoPresenter;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumVoteRepositoryInterface;

final readonly class GetAlbumViewUseCase
{
    private const VOTE_MIN_POSTS = 5;
    private const VOTE_MIN_AGE = 259200; // 3 days since registration

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private AlbumRepositoryInterface $albumRepository,
        private AlbumPhotoRepositoryInterface $photoRepository,
        private AlbumVoteRepositoryInterface $voteRepository,
        private EnsureAlbumAccessUseCase $ensureAccess,
        private PhotoPresenter $photoPresenter,
        private CurrentUser $currentUser,
    ) {
    }

    public function count(int $albumId): int
    {
        $album = $this->loadAlbum($albumId);
        $this->ensureAccess->execute($album);

        return $this->photoRepository->countByAlbum($album->id);
    }

    public function getPage(int $albumId, int $limit, int $offset): AlbumViewResultDTO
    {
        $album = $this->loadAlbum($albumId);
        $this->ensureAccess->execute($album);

        $items = $this->photoRepository->getPhotosByAlbum($albumId, $limit, $offset);
        $photoIds = $items->map(static fn (AlbumPhoto $photo): int => $photo->id)->all();

        $eligible = $this->isViewerEligibleToVote();
        $votedPhotoIds = $eligible
            ? array_flip($this->voteRepository->filterVotedPhotoIds($this->currentUser->id(), $photoIds))
            : [];

        $photos = [];
        foreach ($items as $photo) {
            $canVote = $eligible
                && $photo->user_id !== $this->currentUser->id()
                && ! isset($votedPhotoIds[$photo->id]);
            $photos[] = $this->photoPresenter->present($photo, $canVote);
        }

        $hasAddPhoto = ($album->user_id === $this->currentUser->id() && ! isset($this->currentUser->user()->ban['1']))
            || $this->accessChecker->allows(AlbumPermissions::MODERATE);

        return new AlbumViewResultDTO(
            albumId: $album->id,
            ownerId: $album->user_id,
            albumName: $album->name,
            photos: $photos,
            hasAddPhoto: $hasAddPhoto,
            isUnlocked: $this->ensureAccess->isUnlocked($album),
        );
    }

    public function unlock(int $albumId, string $password): void
    {
        $this->ensureAccess->unlock($this->loadAlbum($albumId), $password);
    }

    public function lock(int $albumId): void
    {
        $this->loadAlbum($albumId);
        $this->ensureAccess->lock($albumId);
    }

    private function loadAlbum(int $albumId): Album
    {
        $album = $this->albumRepository->findById($albumId);
        if ($album === null) {
            throw new AlbumNotFoundException();
        }

        return $album;
    }

    private function isViewerEligibleToVote(): bool
    {
        return ! isset($this->currentUser->user()->ban['1'])
            && $this->currentUser->user()->postforum > self::VOTE_MIN_POSTS
            && $this->currentUser->user()->datereg < (time() - self::VOTE_MIN_AGE);
    }
}
