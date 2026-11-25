<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\DTO\AlbumIndexDTO;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Users\Gender;

final readonly class GetAlbumIndexUseCase
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private AlbumRepositoryInterface $albumRepository,
        private RecentPublicPhotos $recentPhotos,
        private CurrentUser $currentUser,
    ) {
    }

    public function execute(): AlbumIndexDTO
    {
        // Moderators see all albums; regular users only see non-private albums and their own.
        $restrictForUser = $this->accessChecker->allows(AlbumPermissions::MODERATE)
            ? null
            : $this->currentUser->id();

        $men = $this->albumRepository->countOwners(Gender::Male, $restrictForUser);
        $women = $this->albumRepository->countOwners(Gender::Female, $restrictForUser);

        return new AlbumIndexDTO(
            men: $men,
            women: $women,
            albums: $this->albumRepository->countOwners(null, $restrictForUser),
            newPhotos: $this->recentPhotos->count(),
        );
    }
}
