<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Middlewares;

use Johncms\Auth\CurrentUser;
use Johncms\Router\Route;
use Johncms\Router\MiddlewareInterface;
use Symfony\Component\HttpFoundation\Response;
use Johncms\Http\Request;

final readonly class AuthorizedUserMiddleware implements MiddlewareInterface
{
    public function __construct(
        private CurrentUser $currentUser,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (! $this->currentUser->isValid()) {
            if ($request->attributes->getBoolean(Route::MEDIA_REQUEST_ATTRIBUTE)) {
                return new Response('', Response::HTTP_NOT_FOUND, ['Cache-Control' => 'private, no-cache']);
            }

            pageNotFound();
        }

        return $next($request);
    }
}
