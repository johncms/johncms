<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\DTO\EditAlbumContextDTO;
use Johncms\Modules\Album\Application\DTO\SaveAlbumCommand;
use Johncms\Modules\Album\Application\Exceptions\AlbumEditForbiddenException;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\AlbumOwnerNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\AlbumValidationException;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\UseCases\GetEditAlbumContextUseCase;
use Johncms\Modules\Album\Application\UseCases\SaveAlbumUseCase;
use Johncms\Modules\Album\Domain\Enums\AlbumAccess;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class EditAlbumController
{
    public function __construct(
        private AlbumMessages $messages,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetEditAlbumContextUseCase $getContextUseCase,
        private SaveAlbumUseCase $saveAlbumUseCase,
    ) {
    }

    public function createForm(int $id): ViewResponse
    {
        $context = $this->resolveCreateContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        return $this->renderForm($context, $this->emptyFormData(), []);
    }

    public function createSave(Request $request, int $id): ViewResponse|RedirectResponse
    {
        $context = $this->resolveCreateContext($id);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        return $this->handleSave($request, $context);
    }

    public function editForm(Request $request, int $al): ViewResponse
    {
        $context = $this->resolveEditContext($al);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        return $this->renderForm($context, $this->formDataFromAlbum($context), [], $request->query->getString('from') === 'album');
    }

    public function editSave(Request $request, int $al): ViewResponse|RedirectResponse
    {
        $context = $this->resolveEditContext($al);
        if ($context instanceof ViewResponse) {
            return $context;
        }

        return $this->handleSave($request, $context);
    }

    private function handleSave(Request $request, EditAlbumContextDTO $context): ViewResponse|RedirectResponse
    {
        $fromAlbum = $request->query->getString('from') === 'album';
        $command = $this->buildCommand($request);

        try {
            $this->saveAlbumUseCase->execute($command, $context);
        } catch (AlbumOwnerNotFoundException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (AlbumValidationException $e) {
            return $this->renderForm($context, $command->toFormData(), $e->getErrors(), $fromAlbum);
        }

        $this->messages->add($context->isEdit() ? __('Album successfully changed') : __('Album successfully created'));

        return new RedirectResponse($this->returnUrl($context, $fromAlbum), Response::HTTP_SEE_OTHER);
    }

    private function resolveCreateContext(int $id): EditAlbumContextDTO|ViewResponse
    {
        try {
            return $this->getContextUseCase->forCreate($id);
        } catch (AlbumOwnerNotFoundException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (AlbumEditForbiddenException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_FORBIDDEN);
        }
    }

    private function resolveEditContext(int $al): EditAlbumContextDTO|ViewResponse
    {
        try {
            return $this->getContextUseCase->forEdit($al);
        } catch (AlbumNotFoundException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (AlbumEditForbiddenException $e) {
            return $this->renderError($e->getMessage(), Response::HTTP_FORBIDDEN);
        }
    }

    private function buildCommand(Request $request): SaveAlbumCommand
    {
        return new SaveAlbumCommand(
            name: $request->body('name', ''),
            description: $request->body('description', ''),
            password: $request->body('password', ''),
            access: $request->bodyInt('access'),
        );
    }

    /**
     * @return array{name: string, description: string, access: int}
     */
    private function emptyFormData(): array
    {
        return [
            'name'        => '',
            'description' => '',
            'access'      => AlbumAccess::Public->value,
        ];
    }

    /**
     * @return array{name: string, description: string, access: int}
     */
    private function formDataFromAlbum(EditAlbumContextDTO $context): array
    {
        $album = $context->album;

        return [
            'name'        => $album->name,
            'description' => $album->description,
            'access'      => AlbumAccess::fromStored($album->access)->value,
        ];
    }

    /**
     * @param array{name: string, description: string, access: int} $formData
     * @param list<string> $errors
     */
    private function renderForm(EditAlbumContextDTO $context, array $formData, array $errors, bool $fromAlbum = false): ViewResponse
    {
        $title = $this->title($context);
        $actionUrl = $context->isEdit()
            ? '/album/' . $context->album->id . '/edit' . ($fromAlbum ? '?from=album' : '')
            : '/album/user/' . $context->ownerId . '/create';

        $this->navChain->add(__('Albums'), '/album');
        $userAlbumsLabel = $context->ownerId === $this->currentUser->id() ? __('Your albums') : __('User albums');
        $this->navChain->add($userAlbumsLabel, '/album/user/' . $context->ownerId);
        if ($context->isEdit()) {
            $this->navChain->add($context->album->name, '/album/' . $context->album->id);
        }
        $this->navChain->add($title);

        return new ViewResponse(
            '@album/public/album-form.twig',
            [
                'title'          => $title,
                'page_title'     => $title,
                'error_message'  => $errors,
                'action_url'     => $actionUrl,
                'back_url'       => $this->returnUrl($context, $fromAlbum),
                'form_data'      => $formData,
                'field_height'   => $this->currentUser->user()->config->fieldHeight,
                'keeps_password' => $context->album?->access === AlbumAccess::Password->value && ! empty($context->album->password),
            ],
            $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    private function title(EditAlbumContextDTO $context): string
    {
        return $context->isEdit() ? __('Edit Album') : __('Create Album');
    }

    private function returnUrl(EditAlbumContextDTO $context, bool $fromAlbum): string
    {
        return $fromAlbum && $context->album !== null ? '/album/' . $context->album->id : '/album/user/' . $context->ownerId;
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
