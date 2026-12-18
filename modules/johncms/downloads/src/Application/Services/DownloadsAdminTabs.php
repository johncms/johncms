<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * The tabs of the downloads in the panel, under the name of the module on each of its screens:
 * the files, the sections, the maintenance and the settings. A tab is shown only to whoever may
 * open its screen. The queue of the moderators is the list of the files narrowed to it, so the
 * files carry the number of those waiting.
 */
final readonly class DownloadsAdminTabs
{
    public const string FILES = 'files';
    public const string SECTIONS = 'sections';
    public const string MAINTENANCE = 'maintenance';
    public const string SETTINGS = 'settings';

    public const string SECTIONS_URL = '/admin/downloads/sections';
    public const string MAINTENANCE_URL = '/admin/downloads/maintenance';
    public const string SETTINGS_URL = '/admin/downloads/settings';

    public function __construct(
        private DownloadFileRepositoryInterface $files,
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
            self::FILES       => [__('Files'), FileListControlsMapper::PATH, $this->files->countAwaitingModeration()],
            self::SECTIONS    => [__('Sections'), self::SECTIONS_URL, 0],
            self::MAINTENANCE => [__('Maintenance'), self::MAINTENANCE_URL, 0],
        ];
        // The settings change the site as a whole, so they are for the site owner only.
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
                'tone'   => $key === self::FILES ? 'danger' : '',
            ];
        }

        return $result;
    }
}
