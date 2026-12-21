<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\View;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\Controllers\Admin\SectionListController;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

/**
 * The tabs of the library in the panel, under the name of the module on each of its screens. A
 * tab is shown only to whoever may open its screen. The queue of the moderators is the list of the
 * articles narrowed to it, so the articles carry the number of those waiting.
 */
final readonly class LibraryAdminTabs
{
    public const string ARTICLES = 'articles';
    public const string SECTIONS = 'sections';
    public const string SETTINGS = 'settings';

    public const string SETTINGS_URL = '/admin/library/settings';

    public function __construct(
        private LibraryTextRepositoryInterface $articles,
        private AccessCheckerInterface $access,
    ) {
    }

    /**
     * @param string $active One of the constants of the keys.
     * @return list<array{title: string, url: string, active: bool, count: int, tone: string}>
     */
    public function build(string $active): array
    {
        $tabs = [
            self::ARTICLES => [__('Articles'), ArticleListControls::PATH, $this->articles->countAwaitingModeration()],
            self::SECTIONS => [__('Sections'), SectionListController::URL, 0],
        ];
        // The settings change the site as a whole, so they are for whoever manages its settings.
        if ($this->access->allows(CorePermissions::ADMIN_SETTINGS_MANAGE)) {
            $tabs[self::SETTINGS] = [__('Settings'), self::SETTINGS_URL, 0];
        }

        $result = [];
        foreach ($tabs as $key => [$title, $url, $count]) {
            $result[] = [
                'title'  => $title,
                'url'    => $url,
                'active' => $key === $active,
                'count'  => $count,
                'tone'   => $key === self::ARTICLES ? 'danger' : '',
            ];
        }

        return $result;
    }
}
