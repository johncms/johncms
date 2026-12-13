<?php

declare(strict_types=1);

namespace Johncms\Http\Middleware;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Http\ExceptionResponseFactory;
use Johncms\Http\Request;
use Johncms\Router\MiddlewareInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate of the panel: a page declared with Route::adminArea() opens only with admin.access, on
 * top of whatever permission the route asks for itself. Put in the pipeline by the kernel rather
 * than by each module, so a section of a module cannot forget it.
 *
 * A guest goes to the sign-in screen of the panel, not to the one of the site: that screen is what
 * gives the panel to whoever holds it.
 */
final readonly class AdminAreaAccessMiddleware implements MiddlewareInterface
{
    public function __construct(
        private CurrentUser $currentUser,
        private AccessCheckerInterface $accessChecker,
        private ExceptionResponseFactory $exceptionResponses,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->currentUser->isGuest()) {
            redirect('/admin/login');
        }

        if (! $this->accessChecker->allows(CorePermissions::ADMIN_ACCESS)) {
            return $this->exceptionResponses->forbidden(
                wantsJson: $request->isXmlHttpRequest(),
                message: '',
                adminArea: true,
            );
        }

        return $next($request);
    }
}
