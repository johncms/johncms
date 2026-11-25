<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Middlewares;

use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Modules\Album\Application\Exceptions\AlbumAccessDeniedException;
use Johncms\Modules\Album\Application\Exceptions\AlbumPasswordRequiredException;
use Johncms\Modules\Album\Application\Services\AlbumDiscussionAccess;
use Johncms\Modules\Album\Application\UseCases\EnsureAlbumAccessUseCase;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Router\MiddlewareInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class AlbumCommentReadMiddleware implements MiddlewareInterface
{
    public function __construct(
        private AlbumPhotoRepositoryInterface $photos,
        private AlbumDiscussionAccess $discussion,
        private EnsureAlbumAccessUseCase $access,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (! $request->isMethodSafe()) {
            return $next($request);
        }

        $id = $request->attributes->getInt('id');
        $photo = $this->photos->findById($id);
        if ($photo === null || $photo->album === null || ! $this->discussion->allowsReading()) {
            throw new PageNotFoundException();
        }

        try {
            $this->access->execute($photo->album);
        } catch (AlbumAccessDeniedException) {
            throw new PageNotFoundException();
        } catch (AlbumPasswordRequiredException) {
            $url = '/album/photo/' . $id;
            $comment = $request->attributes->getInt('comment');
            $page = $request->queryInt('page', 1);
            if ($comment > 0) {
                $url .= '?comment=' . $comment;
            } elseif ($page > 1) {
                $url .= '?page=' . $page;
            }

            return new RedirectResponse($url);
        }

        return $next($request);
    }
}
