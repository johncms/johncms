<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Http\UploadedFileMapper;
use Johncms\Modules\Profile\Application\DTO\EditProfileContextDTO;
use Johncms\Modules\Profile\Application\Exceptions\ImageUploadException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileAccessForbiddenException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Application\UseCases\GetEditContextUseCase;
use Johncms\Modules\Profile\Application\UseCases\UploadPhotoUseCase;
use Johncms\Modules\Profile\Application\Services\ProfileBreadcrumb;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final readonly class PhotoController
{
    public function __construct(
        private NavChain $navChain,
        private ProfileBreadcrumb $profileBreadcrumb,
        private Session $session,
        private GetEditContextUseCase $getEditContextUseCase,
        private UploadPhotoUseCase $uploadPhotoUseCase,
        private UploadedFileMapper $uploadedFileMapper,
    ) {
    }

    public function form(int $id): ViewResponse
    {
        $context = $this->resolveContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        return $this->renderForm($context);
    }

    public function upload(Request $request, int $id): ViewResponse
    {
        $context = $this->resolveContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        $uploaded = $request->files->get('imagefile');

        try {
            if (! $uploaded instanceof UploadedFile) {
                throw new ImageUploadException(__('An error occurred'));
            }
            $this->uploadPhotoUseCase->execute($context->profileUser->id, $this->uploadedFileMapper->fromUploadedFile($uploaded));
        } catch (ImageUploadException $e) {
            return $this->renderForm($context, $e->getMessage());
        }

        $this->session->flash('success_message', __('The photo is successfully uploaded'));
        redirect('/profile/' . $context->profileUser->id . '/edit');
    }

    private function renderForm(EditProfileContextDTO $context, ?string $error = null): ViewResponse
    {
        $title = __('Upload Photo');

        $this->profileBreadcrumb->add($context->profileUser->id, $context->profileUser->name);
        $this->navChain->add($title);

        return new ViewResponse(
            '@profile/public/images.twig',
            [
                'max_file_size' => (int) config('johncms.flsz'),
                'title'         => $title,
                'page_title'    => $title,
                'preview_url'   => $context->profileUser->photo['photo_preview'] ?? null,
                'avatar_id'     => null,
                'errors'        => $error === null ? [] : [$error],
                'form_action'   => '/profile/' . $context->profileUser->id . '/edit/photo',
                'back_url'      => '/profile/' . $context->profileUser->id . '/edit',
            ]
        );
    }

    private function resolveContext(int $id): EditProfileContextDTO|ViewResponse
    {
        try {
            return $this->getEditContextUseCase->execute($id);
        } catch (ProfileNotFoundException $e) {
            return $this->renderError($e->getMessage());
        } catch (ProfileAccessForbiddenException $e) {
            return $this->renderError($e->getMessage(), 403);
        }
    }

    private function renderError(string $message, int $status = 200): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'   => __('Upload Photo'),
                'type'    => 'alert-danger',
                'message' => $message,
            ],
            $status
        );
    }
}
