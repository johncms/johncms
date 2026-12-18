<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\ImportFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\ImportFileException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\ImportDownloadFileUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Importing a file by its link into a category, from the panel. A refused import comes back to
 * the form with what was typed.
 */
final readonly class ImportFileController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadCategoryRepositoryInterface $categories,
        private ImportDownloadFileUseCase $importFile,
        private Session $session,
    ) {
    }

    public function form(int $id): ViewResponse
    {
        $category = $this->category($id);

        return $this->render($category, new ImportFileDTO(url: '', linkText: __('Download')), []);
    }

    public function store(Request $request, int $id): ViewResponse
    {
        $category = $this->category($id);
        $screenshot = $request->files->get('screen');
        $form = new ImportFileDTO(
            url: $request->body('url'),
            filename: $request->body('filename'),
            title: $request->body('title'),
            linkText: $request->body('link_text'),
            description: $request->body('description'),
            screenshotPath: $screenshot instanceof UploadedFile && $screenshot->isValid() ? $screenshot->getPathname() : null,
        );

        try {
            $screenshotError = $this->importFile->execute($category, $form);
        } catch (ImportFileException $e) {
            return $this->render($category, $form, $e->errors);
        }

        $this->session->flash(
            'success_message',
            $screenshotError === null ? __('File attached') : sprintf(__('File attached. Screenshot not attached: %s'), $screenshotError)
        );
        redirect(FileListControlsMapper::PATH . '?section=' . $category->id);
    }

    private function category(int $id): DownloadCategory
    {
        $category = $this->categories->findById($id);

        if ($category === null || ! is_dir($category->dir)) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        return $category;
    }

    /**
     * @param list<string> $errors
     */
    private function render(DownloadCategory $category, ImportFileDTO $form, array $errors): ViewResponse
    {
        $title = __('File import');
        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add($category->rus_name, FileListControlsMapper::PATH . '?section=' . $category->id);
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/import.twig', [
            'title'       => $title,
            'page_title'  => $title,
            'module_menu' => ['/admin/downloads' => true],
            'category'    => $category->rus_name,
            'action_url'  => '/admin/downloads/maintenance/' . $category->id . '/import',
            'cancel_url'  => FileListControlsMapper::PATH . '?section=' . $category->id,
            'extensions'  => CategoryUploadRules::format($this->importFile->allowedExtensions($category)),
            'fields'      => [
                'url'         => $form->url,
                'filename'    => $form->filename,
                'title'       => $form->title,
                'link_text'   => $form->linkText,
                'description' => $form->description,
            ],
            'errors'      => $errors,
        ]);
    }
}
