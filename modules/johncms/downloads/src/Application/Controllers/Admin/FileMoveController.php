<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\CategoryTreeRowMapper;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\MoveFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\RecountCategoriesUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\NavChain;

/** Moves a file, with its additional files, into another section. */
final readonly class FileMoveController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadFileRepositoryInterface $files,
        private DownloadCategoryRepositoryInterface $categories,
        private CategoryTreeRowMapper $tree,
        private MoveFileUseCase $moveFile,
        private RecountCategoriesUseCase $recount,
        private Session $session,
    ) {
    }

    public function form(int $id): ViewResponse
    {
        return $this->render($this->file($id), '');
    }

    public function move(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);
        $target = $this->categories->findById($request->bodyInt('section'));

        if ($target === null || ! is_dir($target->dir)) {
            return $this->render($file, __('Choose the section to move the file to.'));
        }
        if ($target->id === (int) $file->refid) {
            return $this->render($file, __('This is the current directory'));
        }
        if (! is_file($file->dir . '/' . $file->name)) {
            return $this->render($file, __('The file is missing on the disk, so it cannot be moved.'));
        }

        $this->moveFile->execute($file, $target);
        $this->recount->execute();

        $this->session->flash('success_message', sprintf(__('The file is moved to "%s".'), $target->rus_name));
        redirect(FileListControlsMapper::PATH . '/' . $file->id);
    }

    private function file(int $id): DownloadFile
    {
        return $this->files->findFileWithCategory($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function render(DownloadFile $file, string $error): ViewResponse
    {
        $title = __('Move File');
        $fileUrl = FileListControlsMapper::PATH . '/' . $file->id;
        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Files'), FileListControlsMapper::PATH);
        $this->navChain->add((string) $file->rus_name, $fileUrl);
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/file-move.twig', [
            'title'       => $title,
            'page_title'  => $title,
            'module_menu' => ['/admin/downloads' => true],
            'name'        => (string) $file->rus_name,
            'current'     => (string) $file->category?->rus_name,
            // The top level holds no files, so it is no place to move one to.
            'sections'    => array_slice($this->tree->parentOptions($this->categories->tree()), 1),
            'current_id'  => (int) $file->refid,
            'error'       => $error,
            'action_url'  => $fileUrl . '/move',
            'cancel_url'  => $fileUrl,
        ]);
    }
}
