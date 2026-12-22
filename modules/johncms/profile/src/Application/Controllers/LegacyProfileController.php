<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Users\LegacyProfileUrl;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The old addresses of the profiles, still linked from texts, search engines and other sites.
 */
final readonly class LegacyProfileController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $url = LegacyProfileUrl::resolve($request->query->all());
        if ($url === null) {
            throw new PageNotFoundException();
        }

        return new RedirectResponse($url, Response::HTTP_MOVED_PERMANENTLY);
    }
}
