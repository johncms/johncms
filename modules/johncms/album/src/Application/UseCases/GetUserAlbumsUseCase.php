<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\DTO\UserAlbumsResultDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumOwnerNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Users\User;

final readonly class GetUserAlbumsUseCase
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private AlbumRepositoryInterface $albumRepository,
        private CurrentUser $currentUser,
        private AlbumManagement $management,
        private EnsureAlbumAccessUseCase $access,
        private AlbumPhotoRepositoryInterface $photos,
    ) {
    }

    public function execute(int $userId): UserAlbumsResultDTO
    {
        $owner = $this->albumRepository->findUserById($userId);
        if ($owner === null) {
            throw new AlbumOwnerNotFoundException();
        }

        $canModerate = $this->accessChecker->allows(AlbumPermissions::MODERATE);

        // Moderators see all albums; regular users only see non-private albums and their own.
        $restrictForViewer = $canModerate ? null : $this->currentUser->id();
        $albums = $this->albumRepository->getUserAlbums($userId, $restrictForViewer);

        $canManage = $this->management->allows($owner->id);
        $canCreate = $canManage && $albums->count() < AlbumManagement::MAX_ALBUMS;

        $visibleCoverIds = [];
        $lockedCovers = [];
        foreach ($albums as $album) {
            try {
                $this->access->execute($album);
                $visibleCoverIds[] = $album->id;
            } catch (AlbumAccessDeniedException | AlbumPasswordRequiredException) {
                $lockedCovers[$album->id] = true;
            }
        }

        return new UserAlbumsResultDTO(
            owner: $owner,
            albums: $albums,
            canCreate: $canCreate,
            canManage: $canManage,
            coverIds: $this->photos->latestIdsByAlbums($visibleCoverIds, 3),
            lockedCovers: $lockedCovers,
        );
    }
}
