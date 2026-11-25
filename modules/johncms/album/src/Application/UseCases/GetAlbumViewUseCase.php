<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\DTO\AlbumViewResultDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Application\Services\PhotoPresenter;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class GetAlbumViewUseCase
{
    public function __construct(
        private AlbumRepositoryInterface $albumRepository,
        private AlbumPhotoRepositoryInterface $photoRepository,
        private EnsureAlbumAccessUseCase $ensureAccess,
        private PhotoPresenter $photoPresenter,
        private AlbumManagement $management,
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
        $photos = $items->map($this->photoPresenter->present(...))->values()->all();

        return new AlbumViewResultDTO(
            albumId: $album->id,
            ownerId: $album->user_id,
            albumName: $album->name,
            ownerName: $album->user->name ?? '',
            description: $album->description,
            accessMode: AlbumAccess::fromStored($album->access)->value,
            photos: $photos,
            hasAddPhoto: $this->management->allows($album->user_id),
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
}
