<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Library\Application\Exceptions\SettingsFormException;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use Johncms\Seo\MetaTags;
use Johncms\Seo\MetaTagsValidator;

/**
 * Saves the settings of the library.
 */
final readonly class UpdateLibrarySettingsUseCase
{
    public function __construct(
        private LibrarySettingsRepositoryInterface $settings,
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
