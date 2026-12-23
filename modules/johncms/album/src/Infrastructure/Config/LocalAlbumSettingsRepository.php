<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Infrastructure\Config;

use Johncms\Modules\Admin\Infrastructure\Config\LocalConfigWriter;
use Johncms\Modules\Album\Domain\Repository\AlbumSettingsRepositoryInterface;

/**
 * The settings of the albums in the configuration. The switch of the comments keeps the key it
 * had when it was one of the settings of the system (johncms.mod_album_comm in system.local.php),
 * so a site keeps the value it has chosen.
 */
final readonly class LocalAlbumSettingsRepository implements AlbumSettingsRepositoryInterface
{
    public function __construct(
        private LocalConfigWriter $writer,
    ) {
    }

    public function commentsEnabled(): bool
    {
        return (bool) config('johncms.mod_album_comm', false);
    }

    public function saveCommentsEnabled(bool $enabled): void
    {
        $this->writer->write('system.local.php', 'johncms', ['mod_album_comm' => $enabled]);
    }
}
