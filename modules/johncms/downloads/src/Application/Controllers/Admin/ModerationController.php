<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\AdminDialogResponder;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\ApproveAllDownloadFilesUseCase;
use Johncms\Modules\Downloads\Application\UseCases\ApproveDownloadFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\RecountCategoriesUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * Accepting the files of the members that wait for a moderator. The queue is the list of the
 * files narrowed to them (FileListControlsMapper::AWAITING_URL): a file is accepted from its row,
 * the whole queue after a dialog that comes to the modal of the panel alone and to a plain visit
 * as a page.
 */
final readonly class ModerationController
{
    public const string ACCEPT_ALL_URL = FileListControlsMapper::FILE_PATH . '/accept-all';

    public function __construct(
        private DownloadFileRepositoryInterface $files,
        private ApproveDownloadFileUseCase $approveFile,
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
        $page = FileListControlsMapper::FILE_PATH . '/' . $id;
        $back = $request->body('back');
        $name = $this->approveFile->execute($id);
        // Accepted by somebody else a moment ago: there is nothing to report.
        if ($name !== null) {
            $this->recount->execute();
            $this->session->flash('success_message', sprintf(__('The file "%s" is approved.'), $name));
        }

        redirect($back === $page ? $page : $this->listControls->returnUrl($back, FileListControlsMapper::AWAITING_URL));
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
}
