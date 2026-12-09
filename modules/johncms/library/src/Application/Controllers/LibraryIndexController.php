<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\LegacyRedirectHandler;
use Johncms\Modules\Library\Application\Sections\LibrarySectionCards;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\NavChain;

final readonly class LibraryIndexController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private LegacyRedirectHandler $legacyRedirectHandler,
        private LibraryMessages $messages,
        private LibrarySectionTreeReader $sectionTree,
        private LibrarySectionCards $sectionCards,
        private LibraryToolbar $toolbar,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->legacyRedirectHandler->handle($request);

        $this->navChain->add(__('Library'), '/library/');

        $isModerator = $this->accessChecker->allows(LibraryPermissions::MODERATE);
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
            'can_manage' => $isModerator,
            'message'    => $this->messages->pull(),
        ]);
    }
}
