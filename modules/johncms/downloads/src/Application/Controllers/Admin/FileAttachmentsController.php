<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\AdditionalFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Application\Services\AdminDialogResponder;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\AttachAdditionalFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\AttachScreenshotUseCase;
use Johncms\Modules\Downloads\Application\UseCases\DeleteScreenshotUseCase;
use Johncms\Modules\Downloads\Application\UseCases\ManageAdditionalFileUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The screenshots and the additional files of a file, managed from its page in the panel. Every
 * form returns to that page, with what happened in a flash message.
 */
final readonly class FileAttachmentsController
{
    public function __construct(
        private DownloadFileRepositoryInterface $files,
        private AttachScreenshotUseCase $attachScreenshot,
        private DeleteScreenshotUseCase $deleteScreenshot,
        private AttachAdditionalFileUseCase $attachFile,
        private ManageAdditionalFileUseCase $attachments,
        private AdminDialogResponder $dialogs,
        private Session $session,
    ) {
    }

    /** Several pictures may come at once; each is attached or refused on its own. */
    public function uploadScreenshot(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);
        $pictures = $request->files->get('screenshots');
        $pictures = is_array($pictures) ? array_values(array_filter($pictures, static fn (mixed $picture): bool => $picture instanceof UploadedFile)) : [];

        $attached = 0;
        $errors = [];
        foreach ($pictures as $picture) {
            $error = $picture->isValid() ? $this->attachScreenshot->execute($file->id, $picture->getPathname()) : __('Screenshot not attached');
            if ($error === null) {
                $attached++;
            } else {
                $errors[] = $picture->getClientOriginalName() . ': ' . $error;
            }
        }
        if ($pictures === []) {
            $errors[] = __('Screenshot not attached');
        }

        $this->back(
            $file,
            $attached > 0 ? sprintf(n__('%d screenshot is attached.', '%d screenshots are attached.', $attached), $attached) : null,
            $errors !== [] ? implode(' ', array_unique($errors)) : null,
        );
    }

    public function deleteScreenshotDialog(Request $request, int $id, string $name): ViewResponse
    {
        $file = $this->file($id);

        return $this->dialog($request, $file, '@downloads/admin/delete-screenshot-dialog.twig', [
            'title'   => __('Delete screenshot'),
            'preview' => '/downloads/preview/' . $file->id . '/' . rawurlencode($name),
            'action'  => $this->url($file) . '/screenshots/' . rawurlencode($name) . '/delete',
        ]);
    }

    public function deleteScreenshot(int $id, string $name): ViewResponse
    {
        $file = $this->file($id);

        if (! $this->deleteScreenshot->execute($file->id, $name)) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $this->back($file, __('The screenshot was deleted'));
    }

    public function upload(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);
        $upload = $request->files->get('attachment');

        try {
            $uploaded = $upload instanceof UploadedFile && $upload->isValid();
            $this->attachFile->execute($file, new AdditionalFileDTO(
                title: $request->body('title'),
                uploadPath: $uploaded ? $upload->getPathname() : null,
                uploadName: $uploaded ? $upload->getClientOriginalName() : '',
                uploadSize: $uploaded ? (int) $upload->getSize() : 0,
            ));
        } catch (FileFormException $e) {
            $this->back($file, null, implode(' ', $e->errors));
        }

        $this->back($file, __('File attached'));
    }

    public function renameDialog(Request $request, int $id, int $attachmentId): ViewResponse
    {
        $file = $this->file($id);
        $attachment = $this->attachment($file, $attachmentId);

        return $this->dialog($request, $file, '@downloads/admin/rename-attachment-dialog.twig', [
            'title'  => __('Rename the additional file'),
            'name'   => $attachment->name,
            'value'  => $attachment->rus_name,
            'action' => $this->url($file) . '/attachments/' . $attachment->id . '/rename',
        ]);
    }

    public function rename(Request $request, int $id, int $attachmentId): ViewResponse
    {
        $file = $this->file($id);

        try {
            $this->attachments->rename($file, $attachmentId, $request->body('title'));
        } catch (FileNotFoundException) {
            pageNotFound('@admin/pages/errors/404.twig');
        } catch (FileFormException $e) {
            $this->back($file, null, implode(' ', $e->errors));
        }

        $this->back($file, __('The file is saved'));
    }

    public function deleteDialog(Request $request, int $id, int $attachmentId): ViewResponse
    {
        $file = $this->file($id);
        $attachment = $this->attachment($file, $attachmentId);

        return $this->dialog($request, $file, '@downloads/admin/delete-attachment-dialog.twig', [
            'title'  => __('Delete the additional file'),
            'name'   => $attachment->rus_name,
            'action' => $this->url($file) . '/attachments/' . $attachment->id . '/delete',
        ]);
    }

    public function delete(int $id, int $attachmentId): ViewResponse
    {
        $file = $this->file($id);

        try {
            $this->attachments->delete($file, $attachmentId);
        } catch (FileNotFoundException) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $this->back($file, __('The file was deleted'));
    }

    private function file(int $id): DownloadFile
    {
        return $this->files->findFile($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function attachment(DownloadFile $file, int $id): DownloadMoreFile
    {
        try {
            return $this->attachments->find($file, $id);
        } catch (FileNotFoundException) {
            pageNotFound('@admin/pages/errors/404.twig');
        }
    }

    private function url(DownloadFile $file): string
    {
        return FileListControlsMapper::FILE_PATH . '/' . $file->id;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function dialog(Request $request, DownloadFile $file, string $template, array $data): ViewResponse
    {
        return $this->dialogs->respond($request->isXmlHttpRequest(), $template, $data + ['close_url' => $this->url($file)], [(string) $file->rus_name => $this->url($file)]);
    }

    private function back(DownloadFile $file, ?string $success, ?string $error = null): never
    {
        if ($success !== null) {
            $this->session->flash('success_message', $success);
        }
        if ($error !== null) {
            $this->session->flash('error_message', $error);
        }

        redirect($this->url($file));
    }
}
