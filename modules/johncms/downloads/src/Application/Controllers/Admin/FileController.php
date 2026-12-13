<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\FileEditDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Application\Services\AdminDialogResponder;
use Johncms\Modules\Downloads\Application\Services\AudioTagsService;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\DownloadFilePathService;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\DeleteFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\UpdateDownloadFileUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Services\ScreenService;
use Johncms\NavChain;

/**
 * The page of a file in the panel: its title, link and description, its ID3 tags, its screenshots
 * and its additional files; and its deletion.
 */
final readonly class FileController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadFileRepositoryInterface $files,
        private DownloadFilePathService $paths,
        private AudioTagsService $audioTags,
        private UpdateDownloadFileUseCase $updateFile,
        private DeleteFileUseCase $deleteFile,
        private AdminDialogResponder $dialogs,
        private AccessCheckerInterface $access,
        private Session $session,
    ) {
    }

    public function edit(int $id): ViewResponse
    {
        $file = $this->file($id);
        $path = $file->dir . '/' . $file->name;

        return $this->render($file, new FileEditDTO(
            title: (string) $file->rus_name,
            linkText: (string) $file->text,
            description: (string) $file->about,
            audioTags: $this->audioTags->supports($path) ? $this->audioTags->read($path) : null,
        ), []);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);
        $tags = $request->request->all()['audio'] ?? null;
        $form = new FileEditDTO(
            title: $request->body('title'),
            linkText: $request->body('link_text'),
            description: $request->body('description'),
            audioTags: is_array($tags) && $this->audioTags->supports($file->dir . '/' . $file->name)
                ? array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', $tags)
                : null,
        );

        try {
            $this->updateFile->execute($file, $form);
        } catch (FileFormException $e) {
            return $this->render($file, $form, $e->errors);
        }

        $this->session->flash('success_message', __('The file is saved'));
        redirect(FileListControlsMapper::PATH . '/' . $file->id);
    }

    public function deleteDialog(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);

        return $this->dialogs->respond($request->isXmlHttpRequest(), '@downloads/admin/delete-file-dialog.twig', [
            'title'     => __('Delete file'),
            'name'      => $file->rus_name,
            'action'    => FileListControlsMapper::PATH . '/' . $file->id . '/delete',
            'close_url' => FileListControlsMapper::PATH . '/' . $file->id,
        ], [__('Files') => FileListControlsMapper::PATH, (string) $file->rus_name => FileListControlsMapper::PATH . '/' . $file->id]);
    }

    public function delete(int $id): ViewResponse
    {
        try {
            $this->deleteFile->execute($id);
        } catch (FileNotFoundException) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $this->session->flash('success_message', __('The file was deleted'));
        redirect(FileListControlsMapper::PATH);
    }

    private function file(int $id): DownloadFile
    {
        return $this->files->findFileWithCategory($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    /**
     * @param list<string> $errors
     */
    private function render(DownloadFile $file, FileEditDTO $form, array $errors): ViewResponse
    {
        $baseUrl = FileListControlsMapper::PATH . '/' . $file->id;
        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Files'), FileListControlsMapper::PATH);
        $this->navChain->add((string) $file->rus_name);

        $screenshots = array_map(static fn (array $screen): array => [
            'name'       => $screen['file_name'],
            'url'        => $screen['url'],
            'preview'    => $screen['preview'],
            'delete_url' => $baseUrl . '/screenshots/' . rawurlencode($screen['file_name']) . '/delete',
        ], ScreenService::getScreens($file->id));

        $attachments = $this->files->findAdditionalFiles($file->id)->map(static fn (DownloadMoreFile $more): array => [
            'title'      => $more->rus_name,
            'name'       => $more->name,
            'size'       => FilePresenter::formatFileSize((int) $more->size),
            'rename_url' => $baseUrl . '/attachments/' . $more->id . '/rename',
            'delete_url' => $baseUrl . '/attachments/' . $more->id . '/delete',
        ])->all();

        return new ViewResponse('@downloads/admin/file.twig', [
            'title'           => (string) $file->rus_name,
            'page_title'      => (string) $file->rus_name,
            'module_menu'     => ['/admin/downloads' => true],
            'file'            => [
                'name'     => $file->name,
                'section'  => (string) $file->category?->rus_name,
                'awaiting' => (int) $file->type === 3,
                'missing'  => ! is_file($file->dir . '/' . $file->name),
            ],
            'fields'          => [
                'title'       => $form->title,
                'link_text'   => $form->linkText,
                'description' => $form->description,
            ],
            'audio_tags'      => $form->audioTags,
            'errors'          => $errors,
            'screenshots'     => $screenshots,
            'attachments'     => $attachments,
            'extensions'      => CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS),
            'action_url'      => $baseUrl,
            'screenshot_url'  => $baseUrl . '/screenshots',
            'attachment_url'  => $baseUrl . '/attachments',
            'site_url'        => $this->paths->getFileUrl($file),
            'move_url'        => $this->access->allows(DownloadsPermissions::FILE_MOVE) ? $baseUrl . '/move' : '',
            'delete_url'      => $baseUrl . '/delete',
            'list_url'        => FileListControlsMapper::PATH,
            'success_message' => (string) $this->session->getFlash('success_message'),
            'error_message'   => (string) $this->session->getFlash('error_message'),
        ]);
    }
}
