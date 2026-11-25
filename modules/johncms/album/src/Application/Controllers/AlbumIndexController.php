<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Modules\Album\Application\Services\AlbumFeedNavigation;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\UseCases\GetAlbumIndexUseCase;
use Johncms\NavChain;

final readonly class AlbumIndexController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetAlbumIndexUseCase $getAlbumIndexUseCase,
        private AlbumFeedNavigation $feeds,
        private AlbumManagement $management,
        private AlbumRepositoryInterface $albums,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $data = $this->getAlbumIndexUseCase->execute();

        $userId = $this->currentUser->id();
        $canCreate = $data->photos === []
            && $this->management->allows($userId)
            && $this->albums->countByOwner($userId) < AlbumManagement::MAX_ALBUMS;

        $title = __('Photo albums');
        $this->navChain->add($title, '/album');

        return new ViewResponse(
            '@album/public/index.twig',
            [
                'title'         => $title,
                'page_title'    => $title,
                'data'          => $data,
                'my_albums_url' => '/album/user/' . $userId,
                'filters'       => $this->feeds->items(recentPhotos: $data->newPhotos),
                'create_url'    => $canCreate ? '/album/user/' . $userId . '/create' : '',
            ]
        );
    }
}
