<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\PrivateImageResponse;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoFileMissingException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumImages;
use Johncms\Modules\Album\Application\UseCases\GetPhotoViewUseCase;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

final readonly class PhotoImageController
{
    public function __construct(
        private GetPhotoViewUseCase $view,
        private AlbumImages $images,
        private Session $session,
        private AlbumPhotoRepositoryInterface $photos,
        private CurrentUser $currentUser,
    ) {
    }

    public function __invoke(Request $request, int $img, string $variant): Response
    {
        $size = AlbumImageVariant::tryFrom($variant);

        return $size === null
            ? new Response('', Response::HTTP_NOT_FOUND, ['Cache-Control' => 'private, no-cache'])
            : $this->deliver($request, $img, $size);
    }

    public function download(Request $request, int $img): Response
    {
        return $this->deliver($request, $img, AlbumImageVariant::Original, true);
    }

    private function deliver(Request $request, int $id, AlbumImageVariant $variant, bool $download = false): Response
    {
        try {
            $photo = $this->view->findAccessiblePhoto($id);
            if ($this->session->isStarted()) {
                $this->session->save();
            }
            $file = $this->images->open($photo, $variant);
        } catch (AlbumAccessDeniedException | AlbumPasswordRequiredException) {
            return new Response('', Response::HTTP_FORBIDDEN, ['Cache-Control' => 'private, no-cache']);
        } catch (AlbumPhotoNotFoundException | AlbumPhotoFileMissingException | ImageProcessingException) {
            return new Response('', Response::HTTP_NOT_FOUND, ['Cache-Control' => 'private, no-cache']);
        }

        $stream = $file->stream;
        $response = new PrivateImageResponse(
            static function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            },
            Response::HTTP_OK,
            [
                'Cache-Control'          => 'private, no-cache',
                'Content-Type'           => $file->mime,
                'Content-Length'         => (string) $file->size,
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
        if ($download) {
            $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->name, 'photo'));
        }
        $response->setEtag($file->etag);
        if ($response->isNotModified($request) || $request->isMethod('HEAD')) {
            fclose($stream);
            $response->setContent(null);
        } elseif ($download) {
            $this->photos->recordDownload($this->currentUser->id(), $id, time());
        }

        return $response;
    }
}
