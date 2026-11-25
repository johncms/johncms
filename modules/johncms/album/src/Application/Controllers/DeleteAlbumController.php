<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Modules\Album\Application\DTO\DeleteAlbumContextDTO;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\UseCases\DeleteAlbumUseCase;
use Johncms\Modules\Album\Application\UseCases\GetDeleteAlbumContextUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteAlbumController
{
    public function __construct(
        private AlbumMessages $messages,
        private GetDeleteAlbumContextUseCase $getContextUseCase,
        private DeleteAlbumUseCase $deleteAlbumUseCase,
    ) {
    }

    public function delete(int $al): ViewResponse|RedirectResponse
    {
        $context = $this->resolveContext($al);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        $album = $context->album;
        $ownerId = $album->user_id;

        $this->deleteAlbumUseCase->execute($album);

        $this->messages->add(__('Album deleted'));

        return new RedirectResponse('/album/user/' . $ownerId, Response::HTTP_SEE_OTHER);
    }

    /**
     * Resolve the delete context or, on failure, a rendered error page (with the proper HTTP status set).
     */
    private function resolveContext(int $al): DeleteAlbumContextDTO|ViewResponse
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
