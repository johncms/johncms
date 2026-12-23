<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Menu;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Album\Application\Controllers\Admin\AlbumSettingsController;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\View\Menu\MenuArea;
use Johncms\View\Menu\MenuItem;
use Johncms\View\Menu\MenuItemProviderInterface;

/**
 * The albums in the members' menu, with a count of recent photos in public albums, and their
 * settings in the panel.
 */
final readonly class AlbumMenuItemProvider implements MenuItemProviderInterface
{
    public function __construct(
        private CurrentUser $currentUser,
        private RecentPublicPhotos $recentPhotos,
    ) {
    }

    public function menuItems(): iterable
    {
        if (! $this->currentUser->isValid()) {
            return;
        }

        yield new MenuItem(
            MenuArea::Main,
            d__('album', 'Photo Albums'),
            '/album/',
            icon: 'picasa',
            weight: 70,
            counter: $this->recentPhotos->cachedCount(...),
        );

        yield new MenuItem(
            area: MenuArea::Admin,
            title: d__('album', 'Photo Albums'),
            url: AlbumSettingsController::URL,
            icon: 'image',
            permission: CorePermissions::ADMIN_SETTINGS_MANAGE,
            weight: 60,
        );
    }
}
