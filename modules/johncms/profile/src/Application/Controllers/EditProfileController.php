<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Profile\Application\DTO\EditProfileContextDTO;
use Johncms\Modules\Profile\Application\DTO\UpdateProfileCommand;
use Johncms\Modules\Profile\Application\Exceptions\EditProfileException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileAccessForbiddenException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Application\UseCases\DeleteAvatarUseCase;
use Johncms\Modules\Profile\Application\UseCases\DeletePhotoUseCase;
use Johncms\Modules\Profile\Application\UseCases\GetEditContextUseCase;
use Johncms\Modules\Profile\Application\UseCases\UpdateProfileUseCase;
use Johncms\Modules\Profile\Application\Services\ProfileBreadcrumb;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Users\AvatarCatalogProviderInterface;
use Johncms\Users\Gender;
use Johncms\Users\Messenger;
use Johncms\Users\User;
use Johncms\Users\UserImages;
use Symfony\Component\HttpFoundation\Response;

final readonly class EditProfileController
{
    /** @param iterable<AvatarCatalogProviderInterface> $avatarCatalogs */
    public function __construct(
        private NavChain $navChain,
        private ProfileBreadcrumb $profileBreadcrumb,
        private GetEditContextUseCase $getEditContextUseCase,
        private UpdateProfileUseCase $updateProfileUseCase,
        private DeleteAvatarUseCase $deleteAvatarUseCase,
        private DeletePhotoUseCase $deletePhotoUseCase,
        private Session $session,
        private CurrentUser $currentUser,
        private UserImages $userImages,
        private iterable $avatarCatalogs,
    ) {
    }

    public function form(int $id): ViewResponse
    {
        $context = $this->resolveContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        $successMessage = $this->session->getFlash('success_message');

        return $this->renderForm($context, $this->formDataFromUser($context->profileUser), [], $successMessage);
    }

    public function save(Request $request, int $id): ViewResponse
    {
        $context = $this->resolveContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        $command = $this->buildCommand($request);

        try {
            $this->updateProfileUseCase->execute($command, $context->profileUser);
        } catch (EditProfileException $e) {
            return $this->renderForm($context, $command->toFormData(), $e->getErrors(), null);
        }

        $this->session->flash('success_message', __('Data saved'));
        redirect('/profile/' . $context->profileUser->id . '/edit');
    }

    public function deleteAvatar(int $id): ViewResponse
    {
        $context = $this->resolveContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        $this->deleteAvatarUseCase->execute($context->profileUser->id);
        $this->session->flash('success_message', __('Avatar is successfully removed'));
        redirect('/profile/' . $context->profileUser->id . '/edit');
    }

    public function deletePhoto(int $id): ViewResponse
    {
        $context = $this->resolveContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        $this->deletePhotoUseCase->execute($context->profileUser->id);
        $this->session->flash('success_message', __('Photo is successfully removed'));
        redirect('/profile/' . $context->profileUser->id . '/edit');
    }

    /**
     * Resolve the edit context or, on failure, a rendered error page (with the proper HTTP status set).
     */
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

    private function buildCommand(Request $request): UpdateProfileCommand
    {
        return new UpdateProfileCommand(
            imname: $request->body('imname', ''),
            live: $request->body('live', ''),
            dayb: $request->bodyInt('dayb'),
            monthb: $request->bodyInt('monthb'),
            yearofbirth: $request->bodyInt('yearofbirth'),
            about: $request->body('about', ''),
            mibile: $request->body('mibile', ''),
            mail: $request->body('mail', ''),
            mailvis: $request->bodyInt('mailvis'),
            telegram: $request->body('telegram', ''),
            whatsapp: $request->body('whatsapp', ''),
            www: $request->body('www', ''),
            status: $request->body('status', ''),
            sex: $request->hasBody('sex') ? $request->body('sex') : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formDataFromUser(User $user): array
    {
        return [
            'imname'      => $user->imname,
            'live'        => $user->live,
            'dayb'        => $user->dayb,
            'monthb'      => $user->monthb,
            'yearofbirth' => $user->yearofbirth,
            'about'       => $user->about,
            'mibile'      => $user->mibile,
            'mail'        => $user->mail,
            'mailvis'     => $user->mailvis,
            'telegram'    => Messenger::Telegram->display((string) $user->telegram),
            'whatsapp'    => Messenger::WhatsApp->display((string) $user->whatsapp),
            'www'         => $user->www,
            'status'      => $user->status,
            'sex'         => $user->sex,
        ];
    }

    /**
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $errors
     */
    private function renderForm(EditProfileContextDTO $context, array $formData, array $errors, ?string $successMessage): ViewResponse
    {
        $title = __('Edit Profile');

        $this->profileBreadcrumb->add($context->profileUser->id, $context->profileUser->name);
        $this->navChain->add($title);

        $userArray = $context->profileUser->toArray();
        $userArray['photo'] = $context->profileUser->photo;

        $hasAvatar = $this->userImages->hasAvatar($context->profileUser->id);

        return new ViewResponse(
            '@profile/public/edit.twig',
            [
                'title'           => $title,
                'page_title'      => $title,
                'errors'          => $errors,
                'success_message' => $successMessage,
                'back_url'        => '/profile/' . $context->profileUser->id,
                'form_action'     => '/profile/' . $context->profileUser->id . '/edit',
                'has_avatar'      => $hasAvatar,
                // The catalogue puts the avatar on the profile of whoever opens it.
                'avatar_catalog'  => $context->isSelf ? $this->avatarCatalogUrl() : '',
                'field_height'    => $this->currentUser->user()->config->fieldHeight,
                'user'            => $userArray,
                'form_data'       => $formData,
                'genders'         => Gender::cases(),
                'admin_url'       => $context->hasAdminPage ? '/admin/users/' . $context->profileUser->id . '/edit' : '',
            ]
        );
    }

    /** The first catalogue with something to choose from, or an empty string. */
    private function avatarCatalogUrl(): string
    {
        foreach ($this->avatarCatalogs as $catalog) {
            $url = $catalog->avatarCatalogUrl();
            if ($url !== '') {
                return $url;
            }
        }

        return '';
    }

    private function renderError(string $message, int $status = 200): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'   => __('Edit Profile'),
                'type'    => 'alert-danger',
                'message' => $message,
            ],
            $status
        );
    }
}
