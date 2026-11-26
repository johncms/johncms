<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\UseCases\GetSortAlbumContextUseCase;
use Johncms\Modules\Album\Application\UseCases\MoveAlbumUseCase;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class SortAlbumController
{
    public function __construct(
        private GetSortAlbumContextUseCase $getContextUseCase,
        private MoveAlbumUseCase $moveAlbumUseCase,
    ) {
    }

    public function moveUp(int $al): ViewResponse|RedirectResponse
    {
        $album = $this->resolveContext($al);
        if ($album instanceof ViewResponse) {
            return $album;
        }

        $this->moveAlbumUseCase->moveUp($album);

        return new RedirectResponse('/album/user/' . $album->user_id . '#album-' . $album->id, Response::HTTP_SEE_OTHER);
    }

    public function moveDown(int $al): ViewResponse|RedirectResponse
    {
        $album = $this->resolveContext($al);
        if ($album instanceof ViewResponse) {
            return $album;
        }

        $this->moveAlbumUseCase->moveDown($album);

        return new RedirectResponse('/album/user/' . $album->user_id . '#album-' . $album->id, Response::HTTP_SEE_OTHER);
    }

    /**
     * Resolve the album with the access guard, or a rendered error page (with the proper HTTP status set).
     */
    private function resolveContext(int $al): Album|ViewResponse
    {
        try {
            return $this->getContextUseCase->execute($al);
        } catch (AlbumNotFoundException $e) {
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
                'title'   => __('Albums'),
                'type'    => 'alert-danger',
                'message' => $message,
            ],
            $status
        );
    }
}
