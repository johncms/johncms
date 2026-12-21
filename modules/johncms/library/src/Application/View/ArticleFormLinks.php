<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\View;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Access\LibraryPanelAccess;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;

/**
 * Where the public pages lead to write an article or to change one: a moderator to the form of the
 * panel, a member to the form of the site. Empty for a visitor who may do neither.
 */
final readonly class ArticleFormLinks
{
    public function __construct(
        private LibraryPanelAccess $panelAccess,
        private LibraryAccess $libraryAccess,
        private CurrentUser $currentUser,
    ) {
    }

    /** @param bool $openToMembers Whether the members write articles in the section. */
    public function create(int $sectionId, bool $openToMembers): string
    {
        if ($this->panelAccess->allows()) {
            return ArticleListControls::newUrl($sectionId);
        }

        return $openToMembers && $this->libraryAccess->mayWrite() ? '/library/article/create?id=' . $sectionId : '';
    }

    public function edit(int $articleId, int $uploaderId): string
    {
        if ($this->panelAccess->allows()) {
            return ArticleListControls::editUrl($articleId);
        }

        return $this->libraryAccess->mayWrite() && $uploaderId === $this->currentUser->id() ? '/library/article/' . $articleId . '/edit' : '';
    }
}
