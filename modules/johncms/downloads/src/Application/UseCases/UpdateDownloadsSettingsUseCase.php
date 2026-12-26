<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Downloads\Application\Exceptions\SettingsFormException;
use Johncms\Modules\Downloads\Application\Services\MetaTagsValidator;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;

/**
 * Saves the settings of the downloads.
 */
final readonly class UpdateDownloadsSettingsUseCase
{
    public function __construct(
        private DownloadsSettingsRepositoryInterface $settings,
        private MetaTagsValidator $metaValidator,
    ) {
    }

    /**
     * @throws ConfigWriteException
     * @throws SettingsFormException
     */
    public function execute(bool $commentsEnabled, MetaTags $indexMeta): void
    {
        $this->metaValidator->validate($indexMeta)->throwIfInvalid(
            static fn (array $errors): SettingsFormException => new SettingsFormException($errors)
        );

        $this->settings->save($commentsEnabled, $indexMeta);
    }
}
