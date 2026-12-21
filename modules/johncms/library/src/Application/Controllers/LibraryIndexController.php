<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryPanelAccess;
use Johncms\Modules\Library\Application\Controllers\Admin\SectionListController;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\LegacyRedirectHandler;
use Johncms\Modules\Library\Application\Sections\LibrarySectionCards;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\NavChain;

final readonly class LibraryIndexController
{
    public function __construct(
        private NavChain $navChain,
        private LegacyRedirectHandler $legacyRedirectHandler,
        private LibraryMessages $messages,
        private LibrarySectionTreeReader $sectionTree,
        private LibrarySectionCards $sectionCards,
        private LibraryToolbar $toolbar,
        private CanonicalUrlBuilder $canonicalUrls,
        private LibraryPanelAccess $panelAccess,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->legacyRedirectHandler->handle($request);

        $this->navChain->add(__('Library'), '/library/');

        $tree = $this->sectionTree->read();
        $sections = $this->sectionCards->under($tree, 0);

        return new ViewResponse('@library/public/index.twig', [
            'title'      => __('Library'),
            'canonical'  => $this->canonicalUrls->build($request, '/library/'),
            'page_title' => __('Library'),
            'sections'   => $sections,
            'stat'       => [
                'sections' => count($sections),
                'articles' => $tree->articlesWithin(0),
            ],
            'toolbar'    => $this->toolbar->data(),
            'manage_url' => $this->panelAccess->allows() ? SectionListController::URL : '',
            'message'    => $this->messages->pull(),
        ]);
    }
}
