<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Menu;

use Johncms\Cache\CacheInterface;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\View\Menu\MenuArea;
use Johncms\View\Menu\MenuItem;
use Johncms\View\Menu\MenuItemProviderInterface;

/**
 * The library in the main menu, with the articles of the last days. The count is the same for
 * every visitor, so it is kept for a while under the tag of the counters.
 *
 * And in the menu of the panel, for those who manage it.
 */
final readonly class LibraryMenuItemProvider implements MenuItemProviderInterface
{
    public function __construct(
        private LibraryTextRepositoryInterface $texts,
        private CacheInterface $cache,
    ) {
    }

    public function menuItems(): iterable
    {
        yield new MenuItem(
            MenuArea::Main,
            d__('library', 'Library'),
            '/library/',
            icon: 'text',
            permission: LibraryPermissions::VIEW,
            weight: 50,
            counter: fn (): int => $this->cache->remember(
                'library_menu_new_texts',
                3200,
                fn (): int => $this->texts->countNew(),
                ['counters']
            ),
        );

        yield new MenuItem(
            area: MenuArea::Admin,
            title: d__('library', 'Library'),
            url: ArticleListControls::PATH,
            icon: 'book-open',
            permission: LibraryPermissions::MODERATE,
            weight: 50,
            // The articles waiting for a moderator: the staff see there is work without opening the module.
            counter: fn (): int => $this->texts->countAwaitingModeration(),
        );
    }
}
