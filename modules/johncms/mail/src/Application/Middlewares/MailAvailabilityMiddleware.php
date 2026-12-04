<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Middlewares;

use Johncms\Http\Request;
use Johncms\Router\MiddlewareInterface;
use Johncms\Updates\SystemOperationContext;
use Johncms\Updates\SystemUpdateStateInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the mail until an update of it completes: the update imports the letters of 9.x, and a
 * message written meanwhile would land among them.
 */
final readonly class MailAvailabilityMiddleware implements MiddlewareInterface
{
    private const string MODULE = 'johncms/mail';

    public function __construct(
        private SystemUpdateStateInterface $state,
        private SystemOperationContext $context,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->context->isActive() || ! $this->state->isRequiredFor(self::MODULE)) {
            return $next($request);
        }

        $message = __('Messages are unavailable until the site update completes.');
        if ($request->isXmlHttpRequest() || str_contains($request->headers->get('Accept', ''), 'application/json')) {
            return new JsonResponse(['message' => $message], Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => '300']);
        }

        return new Response($message, Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => '300', 'Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
