<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Exceptions\AlbumOwnerNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\Services\AlbumImages;
use Johncms\Modules\Album\Application\Services\AlbumManagement;
use Johncms\Modules\Album\Application\UseCases\GetUserAlbumsUseCase;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
use Johncms\NavChain;
use Johncms\Users\ProfileLinksInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class UserAlbumsController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetUserAlbumsUseCase $useCase,
        private AlbumMessages $messages,
        private ProfileLinksInterface $profileLinks,
    ) {
    }

    public function __invoke(int $id): ViewResponse
    {
        try {
            $result = $this->useCase->execute($id);
        } catch (AlbumOwnerNotFoundException $e) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Albums'),
                    'type'    => 'alert-danger',
                    'message' => $e->getMessage(),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $owner = $result->owner;

        $albums = [];
        $totalPhotos = 0;
        $last = $result->albums->count() - 1;
        foreach ($result->albums->values() as $index => $album) {
            $totalPhotos += $album->photos_count;
            $coverIds = $result->coverIds[$album->id] ?? [];
            $coverId = $coverIds[0] ?? null;

            $row = [
                'id'           => $album->id,
                'name'         => $album->name,
                'description'  => $album->description,
                'count_photos' => $album->photos_count,
                'album_url'    => '/album/' . $album->id,
                'has_edit'     => $result->canManage,
                'mode'         => AlbumAccess::fromStored($album->access)->value,
                'cover'        => $coverId !== null ? AlbumImages::url($coverId, AlbumImageVariant::Tile) : null,
                'coverLarge'   => $coverId !== null ? AlbumImages::url($coverId, AlbumImageVariant::TileLarge) : null,
                'coverLocked'  => isset($result->lockedCovers[$album->id]),
                // The two photos before the cover fill the side of a collage; an album with fewer keeps one picture
                'coverSide'    => count($coverIds) === 3
                    ? array_map(static fn (int $id): string => AlbumImages::url($id, AlbumImageVariant::Tile), array_slice($coverIds, 1))
                    : [],
            ];

            if ($result->canManage) {
                $row['up_url'] = $index > 0 ? '/album/' . $album->id . '/move-up' : '';
                $row['down_url'] = $index < $last ? '/album/' . $album->id . '/move-down' : '';
                $row['edit_url'] = '/album/' . $album->id . '/edit';
                $row['delete_url'] = '/album/' . $album->id . '/delete';
            }

            $albums[] = $row;
        }

        $isSelf = $owner->id === $this->currentUser->id();
        $title = $isSelf ? __('Your albums') : __('User albums:') . ' ' . $owner->name;

        $this->navChain->add(__('Albums'), '/album');
        $this->navChain->add($isSelf ? __('Your albums') : __('User albums'));

        return new ViewResponse(
            '@album/public/list.twig',
            [
                'title'        => $title,
                'page_title'   => $title,
                'owner'        => [
                    'id'             => $owner->id,
                    'nick'           => $owner->name,
                    'user_is_online' => $owner->is_online,
                    'profile_url'    => $this->profileLinks->urlOf($owner->id),
                    'count_albums'   => $result->albums->count(),
                    'count'          => $totalPhotos,
                ],
                'albums'       => $albums,
                'total_photos' => $totalPhotos,
                'create_url'   => $result->canCreate ? '/album/user/' . $owner->id . '/create' : '',
                'at_limit'     => $result->canManage && ! $result->canCreate,
                'album_limit'  => AlbumManagement::MAX_ALBUMS,
                'message'      => $this->messages->pull(),
            ]
        );
    }
}
