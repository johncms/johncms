<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Album\Application\DTO\AlbumIndexDTO;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Domain\Enums\TopFilter;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;

final readonly class GetAlbumIndexUseCase
{
    public function __construct(
        private AlbumRepositoryInterface $albums,
        private RecentPublicPhotos $recentPhotos,
        private GetTopUseCase $top,
        private GetUsersListUseCase $owners,
    ) {
    }

    public function execute(): AlbumIndexDTO
    {
        return new AlbumIndexDTO(
            albums: $this->albums->countPublic(),
            photoCount: $this->top->count(TopFilter::New),
            newPhotos: $this->recentPhotos->count(),
            photos: $this->top->getPage(TopFilter::New, 12, 0),
            owners: $this->owners->getPage(null, 6, 0),
        );
    }
}
