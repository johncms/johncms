<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumImages;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\UseCases\GetMovePhotoContextUseCase;
use Johncms\Modules\Album\Application\UseCases\MovePhotoUseCase;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class MovePhotoController
{
    public function __construct(
        private AlbumMessages $messages,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private AlbumRepositoryInterface $albumRepository,
        private GetMovePhotoContextUseCase $getContextUseCase,
        private MovePhotoUseCase $movePhotoUseCase,
    ) {
    }

    public function form(int $img): ViewResponse
    {
        $photo = $this->resolveContext($img);
        if ($photo instanceof ViewResponse) {
            return $photo;
        }

        return $this->renderForm($photo);
    }

    private function renderForm(AlbumPhoto $photo, string $error = ''): ViewResponse
    {
        $targets = $this->albumRepository->getUserAlbumsExcept($photo->user_id, $photo->album_id);
        $albums = [];
        foreach ($targets as $album) {
            $albums[] = [
                'id'   => $album->id,
                'name' => $album->name,
            ];
        }

        $title = __('Move image');
        $this->navChain->add(__('Albums'), '/album');
        $userAlbumsLabel = $photo->user_id === $this->currentUser->id() ? __('Your albums') : __('User albums');
        $this->navChain->add($userAlbumsLabel, '/album/user/' . $photo->user_id);
        $this->navChain->add($photo->album->name ?? '', '/album/' . $photo->album_id);
        $this->navChain->add(__('Photo'), '/album/photo/' . $photo->id);
        $this->navChain->add($title);

        return new ViewResponse(
            '@album/public/move-photo.twig',
            [
                'title'      => $title,
                'page_title' => $title,
                'action_url' => '/album/photo/' . $photo->id . '/move',
                'back_url'   => '/album/photo/' . $photo->id,
                'albums'     => $albums,
                'image_url'  => AlbumImages::url($photo->id, AlbumImageVariant::Tile),
                'error_message' => $error,
            ],
            $error === '' ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    public function move(Request $request, int $img): ViewResponse|RedirectResponse
    {
        $photo = $this->resolveContext($img);
        if ($photo instanceof ViewResponse) {
            return $photo;
        }

        $targetAlbumId = $request->bodyInt('al');

        try {
            $this->movePhotoUseCase->execute($photo, $targetAlbumId);
        } catch (AlbumNotFoundException $e) {
            return $this->renderForm($photo, $e->getMessage());
        }

        $this->messages->add(__('Image successfully moved to the selected album'));

        return new RedirectResponse('/album/photo/' . $photo->id, Response::HTTP_SEE_OTHER);
    }

    /**
     * Resolve the photo with the access guard, or a rendered error page (with the proper HTTP status set).
     */
    private function resolveContext(int $img): AlbumPhoto|ViewResponse
    {
        try {
            return $this->getContextUseCase->execute($img);
        } catch (AlbumPhotoNotFoundException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (AlbumEditForbiddenException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_FORBIDDEN);
        }
    }

    private function renderError(string $message, int $status): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'    => __('Move image'),
                'type'     => 'alert-danger',
                'message'  => $message,
                'back_url' => '/album',
            ],
            $status
        );
    }
}
