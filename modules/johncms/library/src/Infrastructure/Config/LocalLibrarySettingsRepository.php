<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Infrastructure\Config;

use Johncms\Modules\Admin\Infrastructure\Config\LocalConfigWriter;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use Johncms\Seo\MetaTags;

/**
 * The settings of the library in the configuration. The switch of the comments keeps the key it
 * had when it was one of the settings of the system (johncms.mod_lib_comm in system.local.php),
 * so a site keeps the value it has chosen.
 */
final readonly class LocalLibrarySettingsRepository implements LibrarySettingsRepositoryInterface
{
    public function __construct(
        private LocalConfigWriter $writer,
    ) {
    }

    public function commentsEnabled(): bool
    {
        return (bool) config('johncms.mod_lib_comm', false);
    }

    public function indexMeta(): MetaTags
    {
        return new MetaTags(
            (string) config('johncms.library_meta_title', ''),
            (string) config('johncms.library_meta_description', ''),
        );
    }

    public function save(bool $commentsEnabled, MetaTags $indexMeta): void
    {
        $this->writer->write('system.local.php', 'johncms', [
            'mod_lib_comm'             => $commentsEnabled,
            'library_meta_title'       => $indexMeta->title,
            'library_meta_description' => $indexMeta->description,
        ]);
    }
}
