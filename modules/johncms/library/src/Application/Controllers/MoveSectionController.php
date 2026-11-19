<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Moves a section one place up or down among the sections beside it.
 */
final readonly class MoveSectionController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private LibraryCategoryPathService $categoryPathService,
    ) {
    }

    public function __invoke(Request $request, int $id): Response
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return new Response('', Response::HTTP_FORBIDDEN);
        }

        $direction = (string) $request->request->get('direction', '');
        if (! in_array($direction, ['up', 'down'], true)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $section = LibraryCategory::query()->find($id) ?? throw new PageNotFoundException();
        $parentId = (int) $section->getAttribute('parent');

        // The places are numbered anew, so sections that share one still move.
        $siblings = array_map('intval', LibraryCategory::query()->where('parent', $parentId)->orderBy('pos')->orderBy('id')->pluck('id')->all());
        $index = (int) array_search($id, $siblings, true);
        $swap = $direction === 'up' ? $index - 1 : $index + 1;

        if (isset($siblings[$swap])) {
            [$siblings[$index], $siblings[$swap]] = [$siblings[$swap], $siblings[$index]];
            foreach ($siblings as $position => $sibling) {
                LibraryCategory::query()->where('id', $sibling)->update(['pos' => $position + 1]);
            }
        }

        return new RedirectResponse($parentId > 0 ? ($this->categoryPathService->getCategoryUrlById($parentId) ?? '/library/') : '/library/');
    }
}
