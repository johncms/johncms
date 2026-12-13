<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Repository;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;

/**
 * The settings of the downloads.
 */
interface DownloadsSettingsRepositoryInterface
{
    /** Whether the members read and write comments on the files. */
    public function commentsEnabled(): bool;

    /**
     * @throws ConfigWriteException
     */
    public function saveCommentsEnabled(bool $enabled): void;
}
