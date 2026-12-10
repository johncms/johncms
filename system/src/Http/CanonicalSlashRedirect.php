<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Http;

use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a page opened without its trailing slash to the address that has it.
 *
 * The router matches a path with and without the slash alike (see RequestPathNormalizer), so a
 * page answers at two addresses. A page names its own address in the canonical: only when that
 * address is the one requested plus a slash is the visitor sent there. Routes that are not pages —
 * files, feeds, endpoints of scripts — name no canonical and keep answering without the slash.
 */
final readonly class CanonicalSlashRedirect
{
    public function redirectFor(Request $request, mixed $result): ?Response
    {
        if (! $result instanceof ViewResponse || $result->status !== Response::HTTP_OK) {
            return null;
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return null;
        }

        $canonical = $result->data['canonical'] ?? null;
        if (! is_string($canonical) || $canonical === '') {
            return null;
        }

        $path = $this->requestPath($request);
        if ($path === '' || str_ends_with($path, '/')) {
            return null;
        }

        $canonicalPath = parse_url($canonical, PHP_URL_PATH);
        if (! is_string($canonicalPath) || rawurldecode($canonicalPath) !== rawurldecode($path) . '/') {
            return null;
        }

        $query = $request->getQueryString();

        return new RedirectResponse(
            url:    $path . '/' . ($query !== null && $query !== '' ? '?' . $query : ''),
            status: Response::HTTP_MOVED_PERMANENTLY,
        );
    }

    /**
     * The path as the visitor typed it: the full request URI rather than getPathInfo(), for the
     * reason RequestPathNormalizer gives.
     */
    private function requestPath(Request $request): string
    {
        $uri = $request->getRequestUri();
        $queryPosition = strpos($uri, '?');

        return $queryPosition === false ? $uri : substr($uri, 0, $queryPosition);
    }
}
