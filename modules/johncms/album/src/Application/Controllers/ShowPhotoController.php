<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Comments\Application\CommentDiscussionView;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Album\Application\Comments\AlbumCommentSubject;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Services\AlbumMessages;
use Johncms\Modules\Album\Application\Services\AlbumDiscussionAccess;
use Johncms\Modules\Album\Application\Services\AlbumImages;
use Johncms\Modules\Album\Application\Services\PhotoPresenter;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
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
        private AlbumMessages $messages,
        private AlbumDiscussionAccess $discussionAccess,
        private AlbumCommentSubject $commentSubject,
        private CommentDiscussionView $discussion,
        private PaginationGuard $paginationGuard,
        private PhotoPresenter $presenter,
    ) {
    }

    public function __invoke(Request $request, int $img): ViewResponse|RedirectResponse
    {
        $url = '/album/photo/' . $img;
        $commentId = $request->queryInt('comment');
        $page = $request->queryInt('page', 1);
        if ($commentId > 0) {
            if (! $this->discussionAccess->allowsReading()) {
                throw new PageNotFoundException();
            }
            $url .= '?comment=' . $commentId;
        } elseif ($page > 1) {
            $url .= '?page=' . $page;
        }

        try {
            if ($request->isMethod('POST')) {
                $this->useCase->unlock($img, $request->body('password'));

                return new RedirectResponse($url, Response::HTTP_SEE_OTHER);
            }

            $albumPhoto = $this->useCase->findAccessiblePhoto($img);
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

        if ($commentId > 0) {
            return new RedirectResponse('/album/photo/' . $img . '/comments/comment/' . $commentId);
        }

        $discussion = null;
        if ($this->discussionAccess->allowsReading()) {
            $subject = $this->commentSubject->forAccessiblePhoto($albumPhoto);
            $pagination = $this->discussion->pagination($subject);
            $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
            if ($redirectUrl !== null) {
                return new RedirectResponse($redirectUrl);
            }
            $discussion = $this->discussion->data($subject, $pagination) + ['titled' => true];
        }
        if ($request->isXmlHttpRequest()) {
            if ($discussion === null) {
                throw new PageNotFoundException();
            }

            return new ViewResponse('@theme/pages/comments-live.twig', ['title' => $this->presenter->title($albumPhoto)] + $discussion);
        }

        $result = $this->useCase->execute($albumPhoto);
        $title = $result->photo->title;
        $this->navChain->add(__('Albums'), '/album');
        $userAlbumsLabel = $result->ownerId === $this->currentUser->id() ? __('Your albums') : __('User albums');
        $this->navChain->add($userAlbumsLabel, '/album/user/' . $result->ownerId);
        $this->navChain->add($result->photo->albumName, '/album/' . $result->albumId);
        $this->navChain->add($title);

        return new ViewResponse(
            '@album/public/show-one.twig',
            [
                'title'           => $title,
                'page_title'      => $title,
                'photo'           => $result->photo,
                'total'           => $result->total,
                'success_message' => $this->messages->pull(),
                'album_list_url'  => '/album/user/' . $result->ownerId,
                'album_url'       => '/album/' . $result->albumId,
                'photo_position'  => $result->position,
                'previous_url'    => $result->previousId !== null ? '/album/photo/' . $result->previousId : null,
                'next_url'        => $result->nextId !== null ? '/album/photo/' . $result->nextId : null,
                'discussion'      => $discussion,
                'previous_image'  => $result->previousId !== null ? AlbumImages::url($result->previousId, AlbumImageVariant::Fit) : '',
                'next_image'      => $result->nextId !== null ? AlbumImages::url($result->nextId, AlbumImageVariant::Fit) : '',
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
