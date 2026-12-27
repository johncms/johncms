<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Updates\UpdateFollowUpInterface;

/** The photos of 9.9 stay at their public addresses until they are moved. */
final readonly class AlbumFilesFollowUp implements UpdateFollowUpInterface
{
    public function __construct(private AlbumFileMigration $migration)
    {
    }

    public function commandName(): string
    {
        return 'album:migrate-files';
    }

    public function isNeeded(): bool
    {
        return $this->migration->isNeeded();
    }
}
