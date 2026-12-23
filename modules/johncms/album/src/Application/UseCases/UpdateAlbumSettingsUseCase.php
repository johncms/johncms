<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Album\Domain\Repository\AlbumSettingsRepositoryInterface;

/**
 * Saves the settings of the albums.
 */
final readonly class UpdateAlbumSettingsUseCase
{
    public function __construct(
        private AlbumSettingsRepositoryInterface $settings,
    ) {
    }

    /**
     * @throws ConfigWriteException
     */
    public function execute(bool $commentsEnabled): void
    {
        $this->settings->saveCommentsEnabled($commentsEnabled);
    }
}
