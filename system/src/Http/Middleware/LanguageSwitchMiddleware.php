<?php

declare(strict_types=1);

namespace Johncms\Http\Middleware;

use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Router\MiddlewareInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes ?setlng= out of the address once the language is switched. The kernel has already kept
 * the choice in the session (LocaleResolver), so the page the visitor is sent back to opens in it.
 *
 * Without this every language link gave the same page under an address of its own: a search
 * engine, which runs no script and keeps no session, crawled each of them as a duplicate. A
 * redirect leaves one address per page. The anchor of the page is kept by the browser itself: a
 * Location without one inherits the anchor of the address it answers.
 *
 * Only a request that reads: a form sent to an address with setlng is not sent again.
 */
final readonly class LanguageSwitchMiddleware implements MiddlewareInterface
{
    private const string PARAMETER = 'setlng';

    public function __construct(
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (! $request->query->has(self::PARAMETER) || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $path = strtok($request->getRequestUri(), '?');

        return new RedirectResponse(
            $this->queryStringBuilder->build(
                path: $path === false ? '/' : $path,
                queryParams: $request->query->all(),
                removeParams: [self::PARAMETER],
            ),
            Response::HTTP_FOUND,
        );
    }
}
