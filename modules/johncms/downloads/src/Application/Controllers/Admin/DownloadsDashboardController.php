<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\CategoryTreeRowMapper;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\NavChain;

/**
 * The downloads in the panel: what waits for the staff, and the whole tree of the categories,
 * each under its parent. The other screens move here from the pages of the catalog one by one.
 */
final readonly class DownloadsDashboardController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadFileRepositoryInterface $files,
        private DownloadCategoryRepositoryInterface $categories,
        private CategoryTreeRowMapper $rowMapper,
        private Session $session,
        private AccessCheckerInterface $accessChecker,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $title = __('Downloads');
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/index.twig', [
            'title'            => $title,
            'page_title'       => $title,
            'module_menu'      => ['/admin/downloads' => true],
            'new_files'        => $this->files->countNewFiles(),
            'awaiting'         => $this->files->countAwaitingModeration(),
            'catalog_url'      => '/downloads/',
            'new_files_url'    => '/downloads/new/',
            'moderation_url'   => '/admin/downloads/moderation',
            'maintenance_url'  => '/admin/downloads/maintenance',
            'files_url'        => FileListControlsMapper::PATH,
            // The settings are for the site owner only.
            'settings_url'     => $this->accessChecker->allows(CorePermissions::ADMIN_SETTINGS_MANAGE) ? '/admin/downloads/settings' : '',
            'rows'             => $this->rowMapper->map($this->categories->tree()),
            'add_category_url' => '/admin/downloads/categories/new',
            // A category deleted or reordered after saving reports here.
            'success_message'  => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
