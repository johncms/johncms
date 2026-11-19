<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\UseCases\DeleteSectionUseCase;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteSectionController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private LibrarySectionTreeReader $sections,
        private DeleteSectionUseCase $deleteSection,
        private LibraryCategoryPathService $categoryPathService,
        private LibraryMessages $messages,
    ) {
    }

    /**
     * Carried out only from a confirmed form (RequireConfirmationMiddleware). A section with
     * contents says what becomes of them: mode=move with the target in move, or mode=all.
     */
    public function __invoke(Request $request, int $id): RedirectResponse|ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Delete'),
                    'type'    => 'alert-danger',
                    'message' => __('Access forbidden'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $section = LibraryCategory::query()->find($id) ?? throw new PageNotFoundException();
        $name = (string) $section->getAttribute('name');
        $parentId = (int) $section->getAttribute('parent');
        $sectionUrl = $this->categoryPathService->getCategoryUrl($section);
        $tree = $this->sections->read();
        $descendants = $tree->descendants($id);
        $isEmpty = $tree->isEmpty($id);
        $mode = (string) $request->request->get('mode', '');

        if ($isEmpty || $mode === 'all') {
            $this->deleteSection->deleteWithContents($section, $descendants);
            $this->messages->add($isEmpty ? __('Section "%s" has been deleted.', $name) : __('Section "%s" has been deleted with all its contents.', $name));
        } elseif ($mode === 'move' && $tree->mayMoveInto($id, $target = (int) $request->request->get('move', 0))) {
            $this->deleteSection->moveAndDelete($section, $target);
            $this->messages->add(__('Section "%s" has been deleted, its contents moved to "%s".', $name, $tree->pathName($target)));
        } else {
            $this->messages->add(__('Choose where the contents of the section go.'), 'error');

            return new RedirectResponse($sectionUrl);
        }

        return new RedirectResponse($parentId > 0 ? ($this->categoryPathService->getCategoryUrlById($parentId) ?? '/library/') : '/library/');
    }
}
