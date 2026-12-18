<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\Services\CategoryTreeRowMapper;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\NavChain;

/**
 * The whole tree of the sections of the downloads in the panel, each under its parent. The name of
 * a section opens its files; what else can be done to it is in the menu of its row.
 */
final readonly class SectionListController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadCategoryRepositoryInterface $categories,
        private CategoryTreeRowMapper $rowMapper,
        private DownloadsAdminTabs $tabs,
        private Session $session,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $heading = __('Downloads');
        $title = __('Sections');
        $this->navChain->add($heading, '/admin/downloads');
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/sections.twig', [
            'title'            => $title . ' — ' . $heading,
            'page_title'       => $heading,
            'module_menu'      => ['/admin/downloads' => true],
            'tabs'             => $this->tabs->build(DownloadsAdminTabs::SECTIONS),
            'rows'             => $this->rowMapper->map($this->categories->tree()),
            'add_category_url' => '/admin/downloads/categories/new',
            // A category deleted or reordered after saving reports here.
            'success_message'  => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
