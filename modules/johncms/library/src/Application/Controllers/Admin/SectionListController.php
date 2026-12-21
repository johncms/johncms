<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Sections\LibrarySectionRows;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryAdminTabs;
use Johncms\NavChain;

/**
 * The whole tree of the sections of the library, each under its parent: the screen the library
 * opens on in the panel.
 */
final readonly class SectionListController
{
    public const string URL = '/admin/library';

    public function __construct(
        private NavChain $navChain,
        private LibrarySectionTreeReader $sections,
        private LibrarySectionRows $rows,
        private LibraryAdminTabs $tabs,
        private Session $session,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $title = __('Library');
        $this->navChain->add($title);

        return new ViewResponse('@library/admin/sections.twig', [
            'title'           => $title,
            'page_title'      => $title,
            'module_menu'     => [self::URL => true],
            'tabs'            => $this->tabs->build(LibraryAdminTabs::SECTIONS),
            'rows'            => $this->rows->map($this->sections->read()),
            'library_url'     => '/library/',
            'add_url'         => LibrarySectionRows::BASE_URL . '/new',
            // A section deleted or saved reports here.
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
