<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryPanelAccess;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\LegacyRedirectHandler;
use Johncms\Modules\Library\Application\Sections\LibrarySectionCards;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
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
        private LibrarySettingsRepositoryInterface $settings,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->legacyRedirectHandler->handle($request);

        $this->navChain->add(__('Library'), '/library/');

        $tree = $this->sectionTree->read();
        $sections = $this->sectionCards->under($tree, 0);

        $ownMeta = $this->settings->indexMeta();
        $meta = new PageMeta($ownMeta->title ?: __('Library'), 1, $ownMeta->description);

        return new ViewResponse('@library/public/index.twig', [
            'title'       => $meta->title,
            'description' => $meta->description,
            'canonical'   => $this->canonicalUrls->build($request, '/library/'),
            'page_title'  => __('Library'),
            'sections'    => $sections,
            'stat'        => [
                'sections' => count($sections),
                'articles' => $tree->articlesWithin(0),
            ],
            'toolbar'     => $this->toolbar->data(),
            'manage_url'  => $this->panelAccess->allows() ? ArticleListControls::PATH : '',
            'message'     => $this->messages->pull(),
        ]);
    }
}
