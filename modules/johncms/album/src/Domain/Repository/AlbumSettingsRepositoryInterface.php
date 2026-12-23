<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Domain\Repository;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;

/**
 * The settings of the albums.
 */
interface AlbumSettingsRepositoryInterface
{
    /** Whether the photos have a discussion. */
    public function commentsEnabled(): bool;

    /**
     * @throws ConfigWriteException
     */
    public function saveCommentsEnabled(bool $enabled): void;
}
