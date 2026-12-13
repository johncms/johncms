<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;

/**
 * Saves the settings of the downloads.
 */
final readonly class UpdateDownloadsSettingsUseCase
{
    public function __construct(
        private DownloadsSettingsRepositoryInterface $settings,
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
