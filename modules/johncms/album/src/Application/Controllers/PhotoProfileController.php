<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoFileMissingException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\UseCases\CopyPhotoToProfileUseCase;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class PhotoProfileController
{
    public function __construct(
        private CopyPhotoToProfileUseCase $copy,
        private AlbumMessages $messages,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(int $img): ViewResponse|RedirectResponse
    {
        $back = '/album/photo/' . $img;

        try {
            $this->copy->execute($img);
        } catch (AlbumPhotoNotFoundException | AlbumPhotoFileMissingException) {
            return $this->error(__('Wrong data'), $back, Response::HTTP_NOT_FOUND);
        } catch (AlbumEditForbiddenException) {
            return $this->error(__('Access denied'), $back, Response::HTTP_FORBIDDEN);
        } catch (ImageProcessingException | StorageException $exception) {
            $this->logger->error('An album photo could not be copied to the profile.', ['photo_id' => $img, 'exception' => $exception]);

            return $this->error(__('The photo could not be copied to the profile.'), $back, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->messages->add(__('Photo added to the profile'));

        return new RedirectResponse($back, Response::HTTP_SEE_OTHER);
    }

    private function error(string $message, string $back, int $status): ViewResponse
    {
        return new ViewResponse('@theme/pages/result.twig', [
            'title'    => __('Add to Profile'),
            'type'     => 'alert-danger',
            'message'  => $message,
            'back_url' => $back,
        ], $status);
    }
}
