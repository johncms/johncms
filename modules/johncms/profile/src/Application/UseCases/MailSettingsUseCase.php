<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Modules\Profile\Application\DTO\UpdateMailSettingsCommand;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\Users\User;

final readonly class MailSettingsUseCase
{
    public function __construct(
        private ProfileUserRepositoryInterface $profileUserRepository,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getCurrent(User $user): array
    {
        $settings = (array) $user->set_mail;
        // 9.x also stored 2, "only friends"; with no friends any more it means the same as 1
        $settings['access'] = (int) ($settings['access'] ?? 0) === 0 ? 0 : 1;

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public function save(UpdateMailSettingsCommand $command, User $user): array
    {
        $settings = (array) $user->set_mail;
        $settings['access'] = $command->access === 1 ? 1 : 0;

        $this->profileUserRepository->saveMailSettings($user->id, $settings);

        return $settings;
    }
}
