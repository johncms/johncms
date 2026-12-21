<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Exceptions\SectionDeletionException;
use Johncms\Modules\Library\Application\Sections\LibrarySectionRows;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\UseCases\DeleteSectionUseCase;
use Johncms\Modules\Library\Application\View\LibraryDialogResponder;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;

/**
 * Deleting a section of the library after a dialog. A section with contents asks where they go:
 * into another section of the same kind, or away together with it.
 */
final readonly class DeleteSectionController
{
    public function __construct(
        private LibrarySectionRepositoryInterface $sections,
        private LibrarySectionTreeReader $sectionTree,
        private DeleteSectionUseCase $deleteSection,
        private LibraryDialogResponder $dialogs,
        private Session $session,
    ) {
    }

    public function dialog(Request $request, int $id): ViewResponse
    {
        return $this->respond($request->isXmlHttpRequest(), $this->section($id), '');
    }

    /** The contents go where the form says: mode=move with the target in move, or mode=all. */
    public function delete(Request $request, int $id): ViewResponse
    {
        $section = $this->section($id);

        try {
            $message = $this->carryOut($section, $request->body('mode'), $request->bodyInt('move'));
        } catch (SectionDeletionException $e) {
            return $this->respond(false, $section, $e->getMessage());
        }

        $this->session->flash('success_message', $message);
        redirect(SectionListController::URL);
    }

    /**
     * @return string What was done, for the moderator.
     * @throws SectionDeletionException
     */
    private function carryOut(LibraryCategory $section, string $mode, int $target): string
    {
        $id = (int) $section->getKey();
        $name = (string) $section->getAttribute('name');
        $tree = $this->sectionTree->read();
        $isEmpty = $tree->isEmpty($id);

        if ($isEmpty || $mode === 'all') {
            $this->deleteSection->deleteWithContents($section, $tree->descendants($id));

            return $isEmpty ? __('Section "%s" has been deleted.', $name) : __('Section "%s" has been deleted with all its contents.', $name);
        }

        if ($mode === 'move' && $tree->mayMoveInto($id, $target)) {
            $this->deleteSection->moveAndDelete($section, $target);

            return __('Section "%s" has been deleted, its contents moved to "%s".', $name, $tree->pathName($target));
        }

        throw new SectionDeletionException(__('Choose where the contents of the section go.'));
    }

    private function section(int $id): LibraryCategory
    {
        return $this->sections->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function respond(bool $asDialog, LibraryCategory $section, string $error): ViewResponse
    {
        $id = (int) $section->getKey();
        $tree = $this->sectionTree->read();

        return $this->dialogs->respond($asDialog, '@library/admin/delete-section-dialog.twig', [
            'title'     => __('Delete section'),
            'name'      => (string) $section->getAttribute('name'),
            'empty'     => $tree->isEmpty($id),
            'sections'  => count($tree->descendants($id)),
            'articles'  => $tree->articlesWithin($id, true),
            'targets'   => $tree->moveTargets($id),
            'error'     => $error,
            'action'    => LibrarySectionRows::BASE_URL . '/' . $id . '/delete',
            'close_url' => SectionListController::URL,
        ]);
    }
}
