<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\UseCases\GetPhotoViewUseCase;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ShowPhotoController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private GetPhotoViewUseCase $useCase,
        private PaginationFactory $paginationFactory,
    ) {
    }

    public function __invoke(Request $request, int $img): ViewResponse|RedirectResponse
    {
        $url = '/album/photo/' . $img;
        $commentId = $request->queryInt('comment');
        if ($commentId > 0) {
            $url .= '?comment=' . $commentId;
        }
        $page = $request->query->has('page') ? max(1, $request->queryInt('page')) : null;
        $addToProfile = $request->query->has('profile');

        try {
            if ($request->isMethod('POST')) {
                $this->useCase->unlock($img, $request->body('password'));

                return new RedirectResponse($url, Response::HTTP_SEE_OTHER);
            }

            $result = $this->useCase->execute($img, $page, $addToProfile);
        } catch (AlbumPhotoNotFoundException) {
            return $this->renderResult(__('Wrong data'), Response::HTTP_NOT_FOUND);
        } catch (AlbumAccessDeniedException $e) {
            return $this->renderResult(
                __('Access denied'),
                Response::HTTP_FORBIDDEN,
                '/album/user/' . $e->ownerId,
                __('Album List'),
            );
        } catch (AlbumPasswordRequiredException $e) {
            return $this->renderPasswordForm($url, $e);
        }

        $title = __('View photo');
        $this->navChain->add(__('Albums'), '/album');
        $userAlbumsLabel = $result->ownerId === $this->currentUser->id() ? __('Your albums') : __('User albums');
        $this->navChain->add($userAlbumsLabel, '/album/user/' . $result->ownerId);
        if ($result->photo !== null) {
            $this->navChain->add($result->photo->albumName, '/album/' . $result->albumId);
        }
        $this->navChain->add($title);

        // One photo per page: the current page is the photo's 1-based position in the album.
        $pagination = $this->paginationFactory->create($result->total, 1, 'page', $result->offset + 1);

        return new ViewResponse(
            '@album/public/show-one.twig',
            [
                'title'           => $title,
                'page_title'      => $title,
                'photo'           => $result->photo,
                'total'           => $result->total,
                'success_message' => $result->successMessage,
                'album_list_url'  => '/album/user/' . $result->ownerId,
                'album_url'       => '/album/' . $result->albumId,
                'pagination'      => $pagination->hasPages() ? $pagination->render() : null,
            ]
        );
    }

    private function renderPasswordForm(string $url, AlbumPasswordRequiredException $e): ViewResponse
    {
        $title = __('Albums');
        return new ViewResponse(
            '@album/public/enter-password.twig',
            [
                'title'         => $title,
                'page_title'    => $title,
                'action_url'    => $url,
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
                'title'         => __('View photo'),
                'type'          => 'alert-danger',
                'message'       => $message,
                'back_url'      => $backUrl,
                'back_url_name' => $backUrlName,
            ],
            $status
        );
    }
}
