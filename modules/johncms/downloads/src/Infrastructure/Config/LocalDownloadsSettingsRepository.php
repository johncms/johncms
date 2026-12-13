<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Infrastructure\Config;

use Johncms\Modules\Admin\Infrastructure\Config\LocalConfigWriter;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;

/**
 * The settings of the downloads in the configuration. The switch of the comments keeps the key it
 * had when it was one of the settings of the system (johncms.mod_down_comm in system.local.php),
 * so a site keeps the value it has chosen.
 */
final readonly class LocalDownloadsSettingsRepository implements DownloadsSettingsRepositoryInterface
{
    public function __construct(
        private LocalConfigWriter $writer,
    ) {
    }

    public function commentsEnabled(): bool
    {
        return (bool) config('johncms.mod_down_comm', false);
    }

    public function saveCommentsEnabled(bool $enabled): void
    {
        $this->writer->write('system.local.php', 'johncms', ['mod_down_comm' => $enabled]);
    }
}
