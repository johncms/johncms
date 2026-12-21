<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;

/**
 * Saves the settings of the library.
 */
final readonly class UpdateLibrarySettingsUseCase
{
    public function __construct(
        private LibrarySettingsRepositoryInterface $settings,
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
