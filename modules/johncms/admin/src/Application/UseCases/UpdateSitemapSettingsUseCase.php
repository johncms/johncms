<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Modules\Admin\Application\DTO\SitemapSettingsDTO;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;

final readonly class UpdateSitemapSettingsUseCase
{
    public function __construct(
        private SystemConfigRepositoryInterface $configRepository,
    ) {
    }

    /**
     * @throws ConfigWriteException
     */
    public function execute(SitemapSettingsDTO $dto): void
    {
        $config = $this->configRepository->getJohncms();

        $config['sitemap'] = [
            'excluded'   => $dto->excluded,
            'additional' => $dto->additional,
        ];

        $this->configRepository->saveJohncms($config);
    }
}
