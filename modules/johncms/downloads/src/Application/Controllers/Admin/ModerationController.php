<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\ApproveAllDownloadFilesUseCase;
use Johncms\Modules\Downloads\Application\UseCases\ApproveDownloadFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\DeleteFileUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\NavChain;

/**
 * The files of the members waiting for a moderator, in the panel: each is accepted by a form or
 * deleted after a dialog, and the whole queue is accepted after a dialog too. A dialog comes to
 * the modal of the panel alone and to a plain visit as a page.
 */
final readonly class ModerationController
{
    private const string URL = DownloadsAdminTabs::MODERATION_URL;

    public function __construct(
        private NavChain $navChain,
        private FilePresenter $filePresenter,
        private DownloadFileRepositoryInterface $files,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private ApproveDownloadFileUseCase $approveFile,
        private ApproveAllDownloadFilesUseCase $approveAllFiles,
        private DeleteFileUseCase $deleteFile,
        private Session $session,
        private DownloadsAdminTabs $tabs,
        private FileListControlsMapper $listControls,
    ) {
    }

    public function index(): ViewResponse
    {
        $heading = __('Downloads');
        $title = __('Moderation');
        $this->navChain->add($heading, '/admin/downloads');
        $this->navChain->add($title);

        $total = $this->files->countAwaitingModeration();
        $pagination = $this->paginationFactory->create($total);
        $redirect = $this->paginationGuard->redirect($pagination);
        if ($redirect !== null) {
            redirect($redirect->url, $redirect->status);
        }

        $rows = [];
        foreach ($this->files->getAwaitingModeration($pagination->getPerPage(), $pagination->getOffset()) as $file) {
            $rows[] = $this->row($file);
        }

        return new ViewResponse('@downloads/admin/moderation.twig', [
            'title'          => $title . ' — ' . $heading,
            'page_title'     => $heading,
            'module_menu'    => ['/admin/downloads' => true],
            'tabs'           => $this->tabs->build(DownloadsAdminTabs::MODERATION),
            'rows'           => $rows,
            'total'          => $total,
            'pagination'     => $pagination->hasPages() ? $pagination->render() : null,
            'message'        => (string) $this->session->getFlash('success_message'),
            'accept_all_url' => self::URL . '/accept-all',
        ]);
    }

    /** Accepted from the list of the files, the file leads back to the list as it was. */
    public function accept(Request $request, int $id): ViewResponse
    {
        $name = $this->approveFile->execute($id);
        // Accepted by somebody else a moment ago: there is nothing to report.
        if ($name !== null) {
            $this->session->flash('success_message', sprintf(__('The file "%s" is approved.'), $name));
        }

        redirect($this->listControls->returnUrl($request->body('back'), self::URL));
    }

    public function acceptAllDialog(Request $request): ViewResponse
    {
        $data = [
            'title'     => __('Accept all files'),
            'total'     => $this->files->countAwaitingModeration(),
            'action'    => self::URL . '/accept-all',
            'close_url' => self::URL,
        ];

        return $this->dialog($request, '@downloads/admin/accept-all-dialog.twig', $data);
    }

    public function acceptAll(): ViewResponse
    {
        $this->approveAllFiles->execute();
        $this->session->flash('success_message', __('All files approved'));
        redirect(self::URL);
    }

    public function deleteDialog(Request $request, int $id): ViewResponse
    {
        $file = $this->files->findFile($id) ?? pageNotFound('@admin/pages/errors/404.twig');
        $data = [
            'title'     => __('Delete file'),
            'name'      => $file->rus_name,
            'action'    => self::URL . '/' . $file->id . '/delete',
            'close_url' => self::URL,
        ];

        return $this->dialog($request, '@downloads/admin/delete-file-dialog.twig', $data);
    }

    public function delete(int $id): ViewResponse
    {
        try {
            $this->deleteFile->execute($id);
        } catch (FileNotFoundException) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $this->session->flash('success_message', __('The file was deleted'));
        redirect(self::URL);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DownloadFile $file): array
    {
        $row = $this->filePresenter->present($file);
        $row['edit_url'] = FileListControlsMapper::FILE_PATH . '/' . $file->id;
        $row['actions'] = [
            [
                'method' => 'post',
                'url'    => self::URL . '/' . $file->id . '/accept',
                'title'  => __('Accept'),
                'icon'   => 'check',
                'danger' => false,
                'fields' => [],
            ],
            [
                'method' => 'get',
                'url'    => self::URL . '/' . $file->id . '/delete',
                'title'  => __('Delete'),
                'icon'   => 'trash-2',
                'danger' => true,
                'dialog' => true,
                'fields' => [],
            ],
        ];

        return $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function dialog(Request $request, string $template, array $data): ViewResponse
    {
        if ($request->isXmlHttpRequest()) {
            return new ViewResponse($template, $data);
        }

        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Moderation'), self::URL);
        $this->navChain->add($data['title']);

        return new ViewResponse('@downloads/admin/dialog-page.twig', [
            // The dialog carries the heading itself.
            'title'       => $data['title'],
            'module_menu' => ['/admin/downloads' => true],
            'dialog'      => $template,
            'data'        => $data,
        ]);
    }
}
