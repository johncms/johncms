<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\UseCases\GetAlbumViewUseCase;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ShowAlbumController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetAlbumViewUseCase $useCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private AlbumMessages $messages,
    ) {
    }

    public function __invoke(Request $request, int $al): ViewResponse|RedirectResponse
    {
        $url = '/album/' . $al;
        try {
            if ($request->isMethod('POST')) {
                $this->useCase->unlock($al, $request->body('password'));

                return new RedirectResponse($url, Response::HTTP_SEE_OTHER);
            }

            $pagination = $this->paginationFactory->create($this->useCase->count($al));
            $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
            if ($redirectUrl !== null) {
                redirect($redirectUrl);
            }

            $result = $this->useCase->getPage(
                $al,
                $pagination->getPerPage(),
                $pagination->getOffset()
            );
        } catch (AlbumNotFoundException) {
            return $this->renderResult(__('Wrong data'), Response::HTTP_NOT_FOUND);
        } catch (AlbumAccessDeniedException $e) {
            return $this->renderResult(
                __('Access denied'),
                Response::HTTP_FORBIDDEN,
                '/album/user/' . $e->ownerId,
                __('Album List'),
            );
        } catch (AlbumPasswordRequiredException $e) {
            return $this->renderPasswordForm($al, $e);
        }

        $title = $result->albumName;
        $this->navChain->add(__('Albums'), '/album');
        $userAlbumsLabel = $result->ownerId === $this->currentUser->id() ? __('Your albums') : __('User albums');
        $this->navChain->add($userAlbumsLabel, '/album/user/' . $result->ownerId);
        $this->navChain->add($result->albumName);

        return new ViewResponse(
            '@album/public/show.twig',
            [
                'title'         => $title,
                'page_title'    => $title,
                'photos'        => $result->photos,
                'total'         => $pagination->getTotal(),
                'has_add_photo' => $result->hasAddPhoto,
                'upload_url'    => '/album/' . $result->albumId . '/upload',
                'lock_url'      => $result->isUnlocked ? $url . '/lock' : '',
                'owner_id'      => $result->ownerId,
                'owner_name'    => $result->ownerName,
                'description'   => $result->description,
                'access_mode'   => $result->accessMode,
                'actions'       => [
                    'edit_url'     => $url . '/edit?from=album',
                    'delete_url'   => $url . '/delete',
                    'up_url'       => '',
                    'down_url'     => '',
                    'count_photos' => $pagination->getTotal(),
                ],
                'pagination'    => $pagination->hasPages() ? $pagination->render() : null,
                'message'       => $this->messages->pull(),
            ]
        );
    }

    public function lock(int $al): ViewResponse|RedirectResponse
    {
        try {
            $this->useCase->lock($al);
        } catch (AlbumNotFoundException) {
            return $this->renderResult(__('Wrong data'), Response::HTTP_NOT_FOUND);
        }

        return new RedirectResponse('/album/' . $al, Response::HTTP_SEE_OTHER);
    }

    private function renderPasswordForm(int $albumId, AlbumPasswordRequiredException $e): ViewResponse
    {
        $title = __('Albums');
        return new ViewResponse(
            '@album/public/enter-password.twig',
            [
                'title'         => $title,
                'page_title'    => $title,
                'action_url'    => '/album/' . $albumId,
                'back_url'      => '/album/user/' . $e->ownerId,
                'error_message' => match (true) {
                    $e->retryAfter > 0    => __('Too many attempts. Try again later.'),
                    $e->incorrectPassword => __('Incorrect Password'),
                    default              => '',
                },
            ],
            match (true) {
                $e->retryAfter > 0    => Response::HTTP_TOO_MANY_REQUESTS,
                $e->incorrectPassword => Response::HTTP_UNPROCESSABLE_ENTITY,
                default              => Response::HTTP_OK,
            }
        );
    }

    private function renderResult(string $message, int $status, string $backUrl = '', string $backUrlName = ''): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'         => __('Albums'),
                'type'          => 'alert-danger',
                'message'       => $message,
                'back_url'      => $backUrl,
                'back_url_name' => $backUrlName,
            ],
            $status
        );
    }
}
