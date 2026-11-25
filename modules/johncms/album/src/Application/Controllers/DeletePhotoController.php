<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\UseCases\DeletePhotoUseCase;
use Johncms\Modules\Album\Application\UseCases\GetDeletePhotoContextUseCase;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeletePhotoController
{
    public function __construct(
        private AlbumMessages $messages,
        private GetDeletePhotoContextUseCase $getContextUseCase,
        private DeletePhotoUseCase $deletePhotoUseCase,
    ) {
    }

    public function delete(int $img): ViewResponse|RedirectResponse
    {
        $photo = $this->resolveContext($img);
        if ($photo instanceof ViewResponse) {
            return $photo;
        }

        $albumId = $photo->album_id;

        $this->deletePhotoUseCase->execute($photo);

        $this->messages->add(__('Image successfully deleted'));

        return new RedirectResponse('/album/' . $albumId, Response::HTTP_SEE_OTHER);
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
                'title'    => __('Delete image'),
                'type'     => 'alert-danger',
                'message'  => $message,
                'back_url' => '/album',
            ],
            $status
        );
    }
}
