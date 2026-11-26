<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers;

use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoNotFoundException;
use Johncms\Modules\Album\Application\Exceptions\VoteNotAllowedException;
use Johncms\Modules\Album\Application\UseCases\GetVotePhotoContextUseCase;
use Johncms\Modules\Album\Application\UseCases\VotePhotoUseCase;
use Johncms\Modules\Album\Domain\Enums\VoteType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class VotePhotoController
{
    public function __construct(
        private GetVotePhotoContextUseCase $getContextUseCase,
        private VotePhotoUseCase $votePhotoUseCase,
    ) {
    }

    public function __invoke(Request $request, int $img, string $type): ViewResponse|RedirectResponse
    {
        $voteType = VoteType::tryFrom($type);
        if ($voteType === null) {
            return $this->renderError(__('Wrong data'), Response::HTTP_NOT_FOUND);
        }

        try {
            $photo = $this->getContextUseCase->execute($img);
            $this->votePhotoUseCase->execute($photo, $voteType);
        } catch (AlbumPhotoNotFoundException) {
            return $this->renderError(__('Wrong data'), Response::HTTP_NOT_FOUND);
        } catch (VoteNotAllowedException) {
            return $this->renderError(__('You cannot vote for this photo.'), Response::HTTP_FORBIDDEN);
        }

        $page = $request->bodyInt('return_page', 1);
        $url = '/album/photo/' . $photo->id . ($page > 1 ? '?page=' . $page : '');

        return new RedirectResponse($url, Response::HTTP_SEE_OTHER);
    }

    private function renderError(string $message, int $status): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'    => __('Albums'),
                'type'     => 'alert-danger',
                'message'  => $message,
                'back_url' => '/album',
            ],
            $status
        );
    }
}
