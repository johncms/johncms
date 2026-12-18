<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Modules\Downloads\Application\Services\DownloadSlugService;
use Symfony\Component\HttpFoundation\JsonResponse;

/** The address the forms of the panel make of a title while it is typed. */
final readonly class DownloadsSlugController
{
    public function __construct(
        private DownloadSlugService $slugs,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse(
            data: ['slug' => $this->slugs->normalize(mb_substr($request->body('name'), 0, 255))],
            headers: ['Cache-Control' => 'no-store'],
        );
    }
}
