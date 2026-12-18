<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Menu;

use Johncms\Cache\CacheInterface;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\View\Menu\MenuArea;
use Johncms\View\Menu\MenuItem;
use Johncms\View\Menu\MenuItemProviderInterface;

/**
 * The downloads in the main menu, with the files of the last days. The count is the same for every
 * visitor, so it is kept for a while under the tag of the counters.
 *
 * And in the menu of the panel, for those who manage them.
 */
final readonly class DownloadsMenuItemProvider implements MenuItemProviderInterface
{
    public function __construct(
        private DownloadFileRepositoryInterface $files,
        private CacheInterface $cache,
    ) {
    }

    public function menuItems(): iterable
    {
        yield new MenuItem(
            MenuArea::Main,
            d__('downloads', 'Downloads'),
            '/downloads/',
            icon: 'download',
            permission: DownloadsPermissions::VIEW,
            weight: 40,
            counter: fn (): int => $this->cache->remember(
                'downloads_menu_new_files',
                600,
                fn (): int => $this->files->countNewFiles(),
                ['counters']
            ),
        );

        yield new MenuItem(
            area: MenuArea::Admin,
            title: d__('downloads', 'Downloads'),
            url: '/admin/downloads',
            icon: 'download',
            permission: DownloadsPermissions::MODERATE,
            weight: 40,
            // The files waiting for a moderator: the staff see there is work without opening the module.
            counter: fn (): int => $this->files->countAwaitingModeration(),
        );
    }
}
