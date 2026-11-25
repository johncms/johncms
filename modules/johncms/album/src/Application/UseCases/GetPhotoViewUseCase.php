<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\DTO\PhotoPageResultDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Application\Services\PhotoPresenter;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;

final readonly class GetPhotoViewUseCase
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private AlbumPhotoRepositoryInterface $photoRepository,
        private EnsureAlbumAccessUseCase $ensureAccess,
        private EnsureVoteAccessUseCase $voteAccess,
        private AlbumManagement $management,
        private PhotoPresenter $photoPresenter,
        private CurrentUser $currentUser,
    ) {
    }

    public function execute(int $photoId): PhotoPageResultDTO
    {
        $photo = $this->loadPhoto($photoId);
        $album = $photo->album;
        $this->ensureAccess->execute($album);

        $detail = $this->photoPresenter->presentDetail(
            $photo,
            $this->voteAccess->canVote($photo),
            $this->commentsEnabled(),
            $this->management->allows($album->user_id),
            $album->user_id === $this->currentUser->id(),
        );

        $neighbors = $this->photoRepository->neighbors($album->id, $photoId);
        $total = $this->photoRepository->countByAlbum($album->id);
        $position = $this->photoRepository->countPhotosAfter($album->id, $photoId) + 1;

        // The displayed counter carries the value before this visitor's first view.
        $this->photoRepository->recordView($this->currentUser->id(), $photo->id, time());

        return new PhotoPageResultDTO(
            albumId: $album->id,
            ownerId: $album->user_id,
            photo: $detail,
            total: $total,
            position: $position,
            previousId: $neighbors['previous'],
            nextId: $neighbors['next'],
        );
    }

    public function unlock(int $photoId, string $password): void
    {
        $this->ensureAccess->unlock($this->loadPhoto($photoId)->album, $password);
    }

    private function loadPhoto(int $photoId): AlbumPhoto
    {
        $photo = $this->photoRepository->findById($photoId);
        if ($photo === null || $photo->album === null) {
            throw new AlbumPhotoNotFoundException();
        }

        return $photo;
    }

    /**
     * The comments of the photos are switched by the setting of the downloads, which is where
     * this module took them from. The setting stays where it is; who may read them past it is
     * the permission.
     */
    private function commentsEnabled(): bool
    {
        $config = config('johncms');

        return ! empty($config['mod_down_comm'])
            || $this->accessChecker->allows(AlbumPermissions::COMMENTS_ALWAYS_VIEW);
    }
}
