<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Checker\CheckSeverity;
use Johncms\Checker\CheckStatus;
use Johncms\Checker\DTO\CheckDefinitionDTO;
use Johncms\Checker\DTO\CheckResultDTO;
use Johncms\Checker\SystemCheckInterface;

final readonly class AlbumStorageCheck implements SystemCheckInterface
{
    private const string ID = 'album.storage_migration';

    public function __construct(private AlbumFileMigration $migration)
    {
    }

    public static function definition(): CheckDefinitionDTO
    {
        return new CheckDefinitionDTO(
            self::ID,
            d__('album', 'Album photo storage'),
            d__('album', 'Photo albums'),
        );
    }

    public function run(): array
    {
        $state = $this->migration->status();
        $ready = ! $state['hasFiles'] && $state['cleanup'] === 0;

        return [new CheckResultDTO(
            id: self::ID,
            name: d__('album', 'Album photo storage'),
            value: sprintf(d__('album', '%d legacy photos, %d pending cleanups'), $state['legacy'], $state['cleanup']),
            status: $ready ? CheckStatus::Passed : CheckStatus::Failed,
            severity: CheckSeverity::Warning,
            description: $ready
                ? d__('album', 'All existing files referenced by albums have left the public directory.')
                : d__('album', 'Run the album file migration. Existing public photo URLs can still be opened.'),
        )];
    }
}
