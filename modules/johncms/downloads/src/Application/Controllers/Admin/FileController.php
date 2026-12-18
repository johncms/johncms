<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\FileEditDTO;
use Johncms\Modules\Downloads\Application\Exceptions\FileFormException;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Application\Services\AdminDialogResponder;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\DownloadFilePathService;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\Services\FileListRowMapper;
use Johncms\Modules\Downloads\Application\Services\PanelUploadLimit;
use Johncms\Modules\Downloads\Application\UseCases\AttachScreenshotUseCase;
use Johncms\Modules\Downloads\Application\UseCases\DeleteFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\ReplaceMainFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\UpdateDownloadFileUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Services\ScreenService;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The page of a file in the panel: its title, link and description, its screenshots and its
 * additional files, with what is known of it beside them; accepting it while it waits for a
 * moderator, and its deletion. The form of the page brings the new screenshots and a new version
 * of the file too.
 */
final readonly class FileController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadFileRepositoryInterface $files,
        private DownloadCategoryRepositoryInterface $categories,
        private DownloadFilePathService $paths,
        private FileListControlsMapper $listControls,
        private FileListRowMapper $rows,
        private UpdateDownloadFileUseCase $updateFile,
        private AttachScreenshotUseCase $attachScreenshot,
        private ReplaceMainFileUseCase $replaceFile,
        private PanelUploadLimit $uploadLimit,
        private DeleteFileUseCase $deleteFile,
        private AdminDialogResponder $dialogs,
        private AccessCheckerInterface $access,
        private Session $session,
    ) {
    }

    public function edit(int $id): ViewResponse
    {
        $file = $this->file($id);

        return $this->render($file, new FileEditDTO(
            title: (string) $file->rus_name,
            linkText: (string) $file->text,
            description: (string) $file->about,
            slug: (string) $file->slug,
        ), []);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);
        $form = new FileEditDTO(
            title: $request->body('title'),
            linkText: $request->body('link_text'),
            description: $request->body('description'),
            slug: $request->body('slug'),
            slugLinked: $request->hasBody('slug_linked'),
        );

        // The browser cannot give the files back to a refused form, so they are kept anyway.
        [$replaced, $notReplaced] = $this->replaceFile($file, $request->files->get('file'));
        [$attached, $notAttached] = $this->attachScreenshots($file, $request->files->get('screenshots'));
        $refused = [...$notReplaced, ...$notAttached];
        $done = array_values(array_filter([
            $replaced ? __('The file is replaced.') : '',
            $attached > 0 ? sprintf(n__('%d screenshot is attached.', '%d screenshots are attached.', $attached), $attached) : '',
        ]));

        try {
            $this->updateFile->execute($file, $form);
        } catch (FileFormException $e) {
            return $this->render($file, $form, [...$e->errors, ...$refused], $done);
        }

        // Not everything was taken: the page says what was refused and what was saved, no success.
        if ($refused !== []) {
            return $this->render($file, $form, $refused, [__('The file is saved'), ...$done]);
        }

        $this->session->flash('success_message', implode(' ', [__('The file is saved'), ...$done]));
        redirect(FileListControlsMapper::FILE_PATH . '/' . $file->id);
    }

    public function deleteDialog(Request $request, int $id): ViewResponse
    {
        $file = $this->file($id);

        return $this->dialogs->respond($request->isXmlHttpRequest(), '@downloads/admin/delete-file-dialog.twig', [
            'title'     => __('Delete file'),
            'name'      => $file->rus_name,
            'action'    => FileListControlsMapper::FILE_PATH . '/' . $file->id . '/delete',
            'close_url' => FileListControlsMapper::FILE_PATH . '/' . $file->id,
        ], [(string) $file->rus_name => FileListControlsMapper::FILE_PATH . '/' . $file->id]);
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

    /**
     * @return array{bool, list<string>} Whether the file was replaced, and why it was not.
     */
    private function replaceFile(DownloadFile $file, mixed $upload): array
    {
        if (! $upload instanceof UploadedFile) {
            return [false, []];
        }
        $name = $upload->getClientOriginalName();
        if (! $upload->isValid()) {
            return [false, [$name . ': ' . $this->uploadLimit->refusal($upload->getError())]];
        }

        try {
            $this->replaceFile->execute($file, $upload->getPathname(), $name);
        } catch (FileFormException $e) {
            return [false, array_map(static fn (string $error): string => $name . ': ' . $error, $e->errors)];
        }

        return [true, []];
    }

    /**
     * Each picture is attached or refused on its own.
     *
     * @return array{int, list<string>} How many were attached, and why the others were not.
     */
    private function attachScreenshots(DownloadFile $file, mixed $pictures): array
    {
        $attached = 0;
        $refused = [];
        foreach (is_array($pictures) ? $pictures : [] as $picture) {
            if (! $picture instanceof UploadedFile) {
                continue;
            }
            $error = $picture->isValid()
                ? $this->attachScreenshot->execute($file->id, $picture->getPathname())
                : $this->uploadLimit->refusal($picture->getError());
            if ($error === null) {
                $attached++;
            } else {
                $refused[] = $picture->getClientOriginalName() . ': ' . $error;
            }
        }

        return [$attached, $refused];
    }

    private function file(int $id): DownloadFile
    {
        return $this->files->findFileWithCategory($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    /**
     * @param list<string> $errors
     * @param list<string> $done   What was done all the same, for a form refused in full or in part.
     */
    private function render(DownloadFile $file, FileEditDTO $form, array $errors, array $done = []): ViewResponse
    {
        $baseUrl = FileListControlsMapper::FILE_PATH . '/' . $file->id;
        $this->navChain->add(__('Downloads'), '/admin/downloads');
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

        // The row of the list knows the picture, the author and the path of the section already.
        $row = $this->rows->map(new Collection([$file]), $this->listControls->sectionPaths($this->categories->tree()), $baseUrl)[0];
        [$plus, $minus] = array_map('intval', explode('|', $file->rate . '|'));

        return new ViewResponse('@downloads/admin/file.twig', [
            'title'           => (string) $file->rus_name,
            'page_title'      => (string) $file->rus_name,
            'module_menu'     => ['/admin/downloads' => true],
            'file'            => [
                'name'        => $file->name,
                'section'     => $row['section'],
                'section_url' => $row['section_url'],
                'author'      => $row['author'],
                'thumb'       => $row['thumb'],
                'icon'        => $row['icon'],
                'size'        => $row['size'],
                'date'        => $row['date'],
                'downloads'   => $row['downloads'],
                'rating'      => ['plus' => $plus, 'minus' => $minus],
                'comments'    => (int) $file->comm_count,
                'awaiting'    => $row['awaiting'],
                'accept'      => $row['accept'],
                'missing'     => ! is_file($file->dir . '/' . $file->name),
            ],
            'fields'          => [
                'title'       => $form->title,
                'link_text'   => $form->linkText,
                'description' => $form->description,
                'slug'        => $form->slug,
                'slug_linked' => $form->slugLinked,
            ],
            'slug_url'        => '/admin/downloads/slug',
            'errors'          => $errors,
            'screenshots'     => $screenshots,
            'attachments'     => $attachments,
            'extensions'      => CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS),
            'accept'          => '.' . implode(',.', CategoryUploadRules::EXTENSIONS),
            'upload_limit'    => ['bytes' => $this->uploadLimit->bytes(), 'label' => $this->uploadLimit->label()],
            'action_url'      => $baseUrl,
            'attachment_url'  => $baseUrl . '/attachments',
            'site_url'        => $this->paths->getFileUrl($file),
            'move_url'        => $this->access->allows(DownloadsPermissions::FILE_MOVE) ? $baseUrl . '/move' : '',
            'delete_url'      => $baseUrl . '/delete',
            'list_url'        => FileListControlsMapper::PATH,
            'done'            => $done,
            'success_message' => (string) $this->session->getFlash('success_message'),
            'error_message'   => (string) $this->session->getFlash('error_message'),
        ]);
    }
}
