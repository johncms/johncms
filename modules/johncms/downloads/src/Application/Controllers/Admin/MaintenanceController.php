<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\UseCases\CleanMissingDownloadsUseCase;
use Johncms\Modules\Downloads\Application\UseCases\RecountCategoriesUseCase;
use Johncms\Modules\Downloads\Application\UseCases\ScanDownloadsDirectoryUseCase;
use Johncms\Modules\Downloads\Application\UseCases\SaveDownloadCategoryUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\NavChain;

/**
 * Keeping the downloads in step with its folders, in the panel: scanning the whole downloads or
 * one category for what was put on disk by hand, deleting the records of what is gone from it
 * (after a dialog) and counting the files of the categories again. Opened for one category
 * (?section=), the page offers to scan that category and to import a file into it.
 */
final readonly class MaintenanceController
{
    private const string URL = DownloadsAdminTabs::MAINTENANCE_URL;

    public function __construct(
        private NavChain $navChain,
        private DownloadCategoryRepositoryInterface $categories,
        private ScanDownloadsDirectoryUseCase $scanDirectory,
        private CleanMissingDownloadsUseCase $cleanMissing,
        private RecountCategoriesUseCase $recount,
        private Session $session,
        private DownloadsAdminTabs $tabs,
    ) {
    }

    public function index(Request $request): ViewResponse
    {
        return $this->render($this->section($request->queryInt('section')), null);
    }

    /** A scan renames files on disk and adds records, so it is only started by a form. */
    public function scan(Request $request): ViewResponse
    {
        set_time_limit(99999);

        $category = $this->section($request->bodyInt('section'));
        if ($category !== null && ! is_dir($category->dir)) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $added = $this->scanDirectory->execute(
            $category !== null ? $category->dir : SaveDownloadCategoryUseCase::ROOT_DIRECTORY,
            $request->bodyInt('extras') === 1,
        );

        return $this->render($category, $added);
    }

    public function cleanDialog(Request $request): ViewResponse
    {
        $category = $this->section($request->queryInt('section'));
        $data = [
            'title'     => __('Remove missing files'),
            'action'    => self::URL . '/clean',
            'close_url' => $this->backUrl($category),
            'section'   => $category !== null ? $category->id : 0,
        ];

        if ($request->isXmlHttpRequest()) {
            return new ViewResponse('@downloads/admin/clean-dialog.twig', $data);
        }

        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Maintenance'), $data['close_url']);
        $this->navChain->add($data['title']);

        return new ViewResponse('@downloads/admin/dialog-page.twig', [
            // The dialog carries the heading itself.
            'title'       => $data['title'],
            'module_menu' => ['/admin/downloads' => true],
            'dialog'      => '@downloads/admin/clean-dialog.twig',
            'data'        => $data,
        ]);
    }

    /** The pass covers the whole downloads whatever the category it was started from. */
    public function clean(Request $request): ViewResponse
    {
        set_time_limit(99999);

        $category = $this->section($request->bodyInt('section'));
        $this->cleanMissing->execute();

        $this->session->flash('success_message', __('Database successfully updated'));
        redirect($this->backUrl($category));
    }

    public function recount(Request $request): ViewResponse
    {
        $category = $this->section($request->bodyInt('section'));
        $this->recount->execute();

        $this->session->flash('success_message', __('Counters updated'));
        redirect($this->backUrl($category));
    }

    /** The category the page was opened for; none for the whole downloads. */
    private function section(int $id): ?DownloadCategory
    {
        if ($id <= 0) {
            return null;
        }

        return $this->categories->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function backUrl(?DownloadCategory $category): string
    {
        return self::URL . ($category !== null ? '?section=' . $category->id : '');
    }

    /**
     * @param array{categories: int, files: int, additional_files: int}|null $added What a scan has
     *                                                                             just added.
     */
    private function render(?DownloadCategory $category, ?array $added): ViewResponse
    {
        $heading = __('Downloads');
        $title = __('Maintenance');
        $this->navChain->add($heading, '/admin/downloads');
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/maintenance.twig', [
            'title'           => $title . ' — ' . $heading,
            'page_title'      => $heading,
            'module_menu'     => ['/admin/downloads' => true],
            'tabs'            => $this->tabs->build(DownloadsAdminTabs::MAINTENANCE),
            'section'         => $category !== null ? ['id' => $category->id, 'title' => $category->rus_name] : null,
            'added'           => $added,
            'scan_url'        => self::URL,
            'clean_url'       => self::URL . '/clean' . ($category !== null ? '?section=' . $category->id : ''),
            'recount_url'     => self::URL . '/recount',
            'import_url'      => $category !== null ? self::URL . '/' . $category->id . '/import' : '',
            'whole_url'       => self::URL,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
