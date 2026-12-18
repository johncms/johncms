<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Exceptions\CategoryDeletionException;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\UseCases\DeleteCategoryUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\NavChain;

/**
 * Deleting a category of the downloads. The confirmation is a dialog that says what goes with it:
 * the modal of the panel asks for it with X-Requested-With and gets the dialog alone, a plain
 * visit gets it as a page, and so does a deletion that was refused.
 */
final readonly class DeleteCategoryController
{
    private const string LIST_URL = DownloadsAdminTabs::SECTIONS_URL;

    public function __construct(
        private NavChain $navChain,
        private DownloadCategoryRepositoryInterface $categories,
        private DeleteCategoryUseCase $deleteCategory,
        private Session $session,
    ) {
    }

    public function index(Request $request, int $id): ViewResponse
    {
        $category = $this->category($id);
        $data = $this->dialog($category, '');

        if ($request->isXmlHttpRequest()) {
            return new ViewResponse('@downloads/admin/delete-category-dialog.twig', $data);
        }

        return $this->page($data);
    }

    public function delete(int $id): ViewResponse
    {
        $category = $this->category($id);

        try {
            $this->deleteCategory->execute($category);
        } catch (CategoryDeletionException $e) {
            return $this->page($this->dialog($category, $e->getMessage()));
        }

        $this->session->flash('success_message', __('The section was deleted'));
        redirect(self::LIST_URL);
    }

    private function category(int $id): DownloadCategory
    {
        return $this->categories->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    /**
     * @return array<string, mixed>
     */
    private function dialog(DownloadCategory $category, string $error): array
    {
        return [
            'title'         => __('Delete Folder'),
            'name'          => $category->rus_name,
            'subcategories' => $this->categories->countChildren($category->id),
            'files'         => $this->categories->countFiles($category->id),
            'error'         => $error,
            'form_action'   => '/admin/downloads/categories/' . $category->id . '/delete',
            'back_url'      => self::LIST_URL,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(array $data): ViewResponse
    {
        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Sections'), self::LIST_URL);
        $this->navChain->add(__('Delete Folder'));

        return new ViewResponse('@downloads/admin/delete-category.twig', [
            // The dialog carries the heading itself.
            'title'       => __('Delete Folder'),
            'module_menu' => ['/admin/downloads' => true],
            'dialog'      => $data,
        ]);
    }
}
