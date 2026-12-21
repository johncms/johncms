<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Symfony\Component\HttpFoundation\JsonResponse;

/** The address the form of a section or of an article makes of its title while it is typed. */
final readonly class LibrarySlugController
{
    public const string URL = '/admin/library/slug';

    public function __construct(
        private LibrarySlugService $slugs,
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
