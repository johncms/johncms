<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Request;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\ImageUploadException;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\UseCases\GetUploadPhotoContextUseCase;
use Johncms\Modules\Album\Application\UseCases\UploadPhotoUseCase;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class UploadPhotoController
{
    public function __construct(
        private AlbumMessages $messages,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetUploadPhotoContextUseCase $getContextUseCase,
        private UploadPhotoUseCase $uploadPhotoUseCase,
        private UploadedFileMapper $uploadedFileMapper,
    ) {
    }

    public function form(int $al): ViewResponse
    {
        $album = $this->resolveContext($al);
        if ($album instanceof ViewResponse) {
            return $album;
        }

        return $this->renderForm($album, []);
    }

    public function upload(Request $request, int $al): ViewResponse|RedirectResponse
    {
        $album = $this->resolveContext($al);
        if ($album instanceof ViewResponse) {
            return $album;
        }

        $uploaded = $request->files->get('imagefile');
        $description = $request->body('description', '');

        try {
            if (! $uploaded instanceof UploadedFile) {
                throw new ImageUploadException(__('An error occurred'));
            }
            $photoId = $this->uploadPhotoUseCase->execute($album, $this->uploadedFileMapper->fromUploadedFile($uploaded), $description);
        } catch (ImageUploadException $e) {
            return $this->renderForm($album, [$e->getMessage()], $description);
        }

        $this->messages->add(__('Image uploaded'));

        return new RedirectResponse('/album/photo/' . $photoId, Response::HTTP_SEE_OTHER);
    }

    /**
     * @param list<string> $errors
     */
    private function renderForm(Album $album, array $errors, string $description = ''): ViewResponse
    {
        $title = __('Upload image');

        $this->navChain->add(__('Albums'), '/album');
        $userAlbumsLabel = $album->user_id === $this->currentUser->id() ? __('Your albums') : __('User albums');
        $this->navChain->add($userAlbumsLabel, '/album/user/' . $album->user_id);
        $this->navChain->add($album->name, '/album/' . $album->id);
        $this->navChain->add($title);

        return new ViewResponse(
            '@album/public/add-photo.twig',
            [
                'title'         => $title,
                'page_title'    => $title,
                'action_url'    => '/album/' . $album->id . '/upload',
                'back_url'      => '/album/' . $album->id,
                'error_message' => $errors,
                'description'   => $description,
                'max_file_size' => (int) config('johncms.flsz'),
                'field_height'  => $this->currentUser->user()->config->fieldHeight,
            ],
            $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY
        );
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
                'title'    => __('Upload image'),
                'type'     => 'alert-danger',
                'message'  => $message,
                'back_url' => '/album',
            ],
            $status
        );
    }
}
