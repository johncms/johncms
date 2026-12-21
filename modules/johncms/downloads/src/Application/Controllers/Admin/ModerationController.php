<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\AdminDialogResponder;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\ApproveAllDownloadFilesUseCase;
use Johncms\Modules\Downloads\Application\UseCases\RecountCategoriesUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * Accepting the files of the members that wait for a moderator, hiding a file from the visitors and
 * publishing it again. The queue is the list of the
 * files narrowed to them (FileListControlsMapper::AWAITING_URL): a file is accepted from its row,
 * the whole queue after a dialog that comes to the modal of the panel alone and to a plain visit
 * as a page.
 */
final readonly class ModerationController
{
    public const string ACCEPT_ALL_URL = FileListControlsMapper::FILE_PATH . '/accept-all';

    public function __construct(
        private DownloadFileRepositoryInterface $files,
        private ApproveAllDownloadFilesUseCase $approveAllFiles,
        private RecountCategoriesUseCase $recount,
        private AdminDialogResponder $dialogs,
        private Session $session,
        private FileListControlsMapper $listControls,
    ) {
    }

    /** The file leads back to the list as it was, or to its own page it was accepted from. */
    public function accept(Request $request, int $id): ViewResponse
    {
        $file = $this->files->findFile($id);
        // Accepted by somebody else a moment ago: there is nothing to report.
        if ($file !== null && $this->files->publishFile($id)) {
            $this->recount->execute();
            $message = $file->isHidden() ? __('The file "%s" is published.') : __('The file "%s" is approved.');
            $this->session->flash('success_message', sprintf($message, $file->rus_name));
        }

        redirect($this->backUrl($request, $id, FileListControlsMapper::AWAITING_URL));
    }

    /** Takes a file away from the visitors: a published one, or one of the queue that is declined. */
    public function hide(Request $request, int $id): ViewResponse
    {
        $file = $this->files->findFile($id);
        if ($file !== null && $this->files->hideFile($id)) {
            $this->recount->execute();
            $this->session->flash('success_message', sprintf(__('The file "%s" is hidden from the visitors.'), $file->rus_name));
        }

        redirect($this->backUrl($request, $id, FileListControlsMapper::PATH));
    }

    public function acceptAllDialog(Request $request): ViewResponse
    {
        return $this->dialogs->respond($request->isXmlHttpRequest(), '@downloads/admin/accept-all-dialog.twig', [
            'title'     => __('Accept all files'),
            'total'     => $this->files->countAwaitingModeration(),
            'action'    => self::ACCEPT_ALL_URL,
            'close_url' => FileListControlsMapper::AWAITING_URL,
        ], []);
    }

    public function acceptAll(): ViewResponse
    {
        $this->approveAllFiles->execute();
        $this->recount->execute();
        $this->session->flash('success_message', __('All files approved'));
        redirect(FileListControlsMapper::PATH);
    }

    private function backUrl(Request $request, int $id, string $default): string
    {
        $page = FileListControlsMapper::FILE_PATH . '/' . $id;
        $back = $request->body('back');

        return $back === $page ? $page : $this->listControls->returnUrl($back, $default);
    }
}
