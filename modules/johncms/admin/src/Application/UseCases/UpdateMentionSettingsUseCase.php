<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Modules\Admin\Application\DTO\MentionSettingsDTO;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;

final readonly class UpdateMentionSettingsUseCase
{
    public const int MAX_PER_TEXT = 50;
    public const int MAX_PER_HOUR = 1000;
    public const int MAX_ACCOUNT_AGE_HOURS = 720;

    public function __construct(
        private SystemConfigRepositoryInterface $configRepository,
    ) {
    }

    /**
     * @throws ConfigWriteException
     */
    public function execute(MentionSettingsDTO $dto): void
    {
        $config = $this->configRepository->getJohncms();

        $config['mentions'] = [
            'max_per_text'          => $this->clamp($dto->maxPerText, self::MAX_PER_TEXT),
            'per_hour'              => $this->clamp($dto->perHour, self::MAX_PER_HOUR),
            'min_account_age_hours' => $this->clamp($dto->minAccountAgeHours, self::MAX_ACCOUNT_AGE_HOURS),
        ];

        $this->configRepository->saveJohncms($config);
    }

    private function clamp(int $value, int $max): int
    {
        return max(0, min($max, $value));
    }
}
