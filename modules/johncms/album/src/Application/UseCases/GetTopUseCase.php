<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\DTO\PhotoViewDTO;
use Johncms\Modules\Album\Application\Services\AlbumPermissions;
use Johncms\Modules\Album\Application\Services\PhotoPresenter;
use Johncms\Modules\Album\Domain\Enums\TopFilter;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;

final readonly class GetTopUseCase
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private AlbumPhotoRepositoryInterface $albumPhotoRepository,
        private PhotoPresenter $photoPresenter,
        private CurrentUser $currentUser,
    ) {
    }

    public function count(TopFilter $filter): int
    {
        return $this->albumPhotoRepository->countTop($filter, $this->restrictForUser(), $this->currentUser->id());
    }

    /**
     * @return list<PhotoViewDTO>
     */
    public function getPage(TopFilter $filter, int $limit, int $offset): array
    {
        $photos = $this->albumPhotoRepository->getTop(
            $filter,
            $this->restrictForUser(),
            $this->currentUser->id(),
            $limit,
            $offset
        );

        return $photos->map($this->photoPresenter->present(...))->values()->all();
    }

    /** Visibility for ranked feeds. The newest feed uses the public-album filter for every viewer. */
    private function restrictForUser(): ?int
    {
        return $this->accessChecker->allows(AlbumPermissions::MODERATE)
            ? null
            : $this->currentUser->id();
    }
}
