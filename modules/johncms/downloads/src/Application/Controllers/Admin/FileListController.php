<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\Services\FileListRowMapper;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;
use Johncms\NavChain;
use Johncms\Users\Repository\UserRepositoryInterface;

/**
 * Every file of the downloads, searched and narrowed to a section or a status: the screen the
 * downloads open on in the panel.
 *
 * The page is a live list: as a search is typed or a filter is picked, its script asks the same
 * address again and puts the parts that changed in place (downloads::admin/files/live). Without the
 * script the same links and form work as plain pages.
 */
final readonly class FileListController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadFileRepositoryInterface $files,
        private DownloadCategoryRepositoryInterface $categories,
        private FileListControlsMapper $controls,
        private FileListRowMapper $rows,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private Session $session,
        private DownloadsAdminTabs $tabs,
        private UserRepositoryInterface $users,
        private AccessCheckerInterface $access,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $filter = $this->controls->fromQuery($request->query->all());
        $tree = $this->categories->tree();
        $section = $filter->sectionId > 0 ? $tree->firstWhere('id', $filter->sectionId) : null;
        // A section that is gone narrows to nothing rather than to everything.
        $directory = $filter->sectionId > 0 ? ($section->dir ?? "\0") : null;

        $pagination = $this->paginationFactory->create($this->files->countForPanel($filter->search, $directory, $filter->status, $filter->authorId));
        $redirect = $this->paginationGuard->redirect($pagination);
        if ($redirect !== null) {
            redirect($redirect->url, $redirect->status);
        }

        $sectionPaths = $this->controls->sectionPaths($tree);
        // The script asks the same address as the page, so it is the list as it is seen.
        $back = $this->controls->returnUrl($request->getRequestUri(), FileListControlsMapper::PATH);

        $data = [
            'controls'   => $this->controls->map($filter, $tree, $this->authorName($filter->authorId)),
            'search'     => $filter->search,
            'rows'       => $this->rows->map(
                $this->files->getForPanel(
                    $filter->search,
                    $directory,
                    $filter->status,
                    $filter->authorId,
                    $filter->sort,
                    $filter->direction,
                    $pagination->getPerPage(),
                    $pagination->getOffset(),
                ),
                $sectionPaths,
                $back,
            ),
            'total'      => $pagination->getTotal(),
            'pagination' => $pagination->render(),
            // The queue of the moderators: offered over the list, accepted at once when it is shown.
            'queue'      => [
                'count'          => $this->files->countAwaitingModeration(),
                'shown'          => $filter->status === DownloadFileListStatus::AWAITING,
                'url'            => FileListControlsMapper::AWAITING_URL,
                'accept_all_url' => ModerationController::ACCEPT_ALL_URL,
            ],
            // A file added from the results goes into the section the list is narrowed to.
            'new_file_url' => FileListControlsMapper::NEW_FILE_PATH . ($section !== null ? '?section=' . $section->id : ''),
            'bulk'       => [
                'action'   => FileBulkController::URL,
                'back'     => $back,
                'limit'    => FileBulkController::LIMIT,
                // Moving is a permission of its own: without it the sections are not offered.
                'sections' => $this->access->allows(DownloadsPermissions::FILE_MOVE) ? $sectionPaths : [],
            ],
        ];

        if ($request->isXmlHttpRequest()) {
            return new ViewResponse('@downloads/admin/files/live.twig', $data);
        }

        $title = __('Downloads');
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/files.twig', $data + [
            'title'           => new PageMeta($title, $pagination->getCurrentPage())->title,
            'page_title'      => $title,
            'module_menu'     => ['/admin/downloads' => true],
            'tabs'            => $this->tabs->build(DownloadsAdminTabs::FILES),
            'catalog_url'     => '/downloads/',
            // The head of the page is not redrawn with the list, so it names no section.
            'add_file_url'    => FileListControlsMapper::NEW_FILE_PATH,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }

    /** The name on the chip of the author; an account that is gone is named by its number. */
    private function authorName(int $authorId): string
    {
        if ($authorId === 0) {
            return '';
        }

        return $this->users->find($authorId)->name ?? '#' . $authorId;
    }
}
