<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\UseCases\GetAlbumPasswordPromptUseCase;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\Response;

/**
 * The password prompt of a protected album, shared by the album and photo pages: the form posts
 * back to the page that was asked for.
 */
final readonly class AlbumPasswordPage
{
    public function __construct(
        private GetAlbumPasswordPromptUseCase $prompt,
        private NavChain $navChain,
        private CurrentUser $currentUser,
    ) {
    }

    public function render(AlbumPasswordRequiredException $required, string $actionUrl): ViewResponse
    {
        $album = $this->prompt->execute($required);
        $ownerAlbumsUrl = '/album/user/' . $album->ownerId;

        $this->navChain->add(__('Albums'), '/album');
        $this->navChain->add($album->ownerId === $this->currentUser->id() ? __('Your albums') : __('User albums'), $ownerAlbumsUrl);
        $this->navChain->add($album->albumName);

        return new ViewResponse(
            '@album/public/enter-password.twig',
            [
                'title'         => $album->albumName,
                // The card names the album in its own heading
                'page_title'    => '',
                'album'         => $album,
                'action_url'    => $actionUrl,
                'back_url'      => $ownerAlbumsUrl,
                'error_message' => match (true) {
                    $required->retryAfter > 0    => __('Too many attempts. Try again later.'),
                    $required->incorrectPassword => __('Incorrect Password'),
                    default                      => '',
                },
            ],
            match (true) {
                $required->retryAfter > 0    => Response::HTTP_TOO_MANY_REQUESTS,
                $required->incorrectPassword => Response::HTTP_UNPROCESSABLE_ENTITY,
                default                      => Response::HTTP_OK,
            }
        );
    }
}
