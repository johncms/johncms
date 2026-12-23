<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Modules\Admin\Application\DTO\RegistrationSettingsDTO;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;

final readonly class UpdateRegistrationSettingsUseCase
{
    public function __construct(private SystemConfigRepositoryInterface $configRepository)
    {
    }

    /**
     * @throws ConfigWriteException
     */
    public function execute(RegistrationSettingsDTO $dto): void
    {
        $config = $this->configRepository->getJohncms();

        $config['user_email_required'] = (int) $dto->emailRequired;
        $config['user_email_confirmation'] = (int) $dto->emailConfirmation;
        $config['registration_moderation'] = $dto->moderation;

        $this->configRepository->saveJohncms($config);
    }
}
