<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Auth\Events\AuthEventLoggerInterface;
use Johncms\Auth\Events\AuthEventType;
use Johncms\Auth\Password\PasswordHasherInterface;
use Johncms\Modules\Profile\Application\DTO\ChangePasswordCommand;
use Johncms\Modules\Profile\Application\Exceptions\ChangePasswordException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;

final readonly class ChangePasswordUseCase
{
    public function __construct(
        private ProfileUserRepositoryInterface $profileUserRepository,
        private CurrentUser $currentUser,
        private PasswordHasherInterface $hasher,
        private AuthEventLoggerInterface $eventLogger,
    ) {
    }

    public function execute(ChangePasswordCommand $command): void
    {
        $profileUser = $this->profileUserRepository->findById($command->profileUserId);
        if ($profileUser === null) {
            throw new ProfileNotFoundException();
        }

        $isSelf = $profileUser->id === $this->currentUser->id();

        $errors = [];
        if ($isSelf) {
            if (! $command->oldPassword || ! $command->newPassword || ! $command->confirmPassword) {
                $errors['_form'][] = __('It is necessary to fill in all fields');
            }
        } elseif (! $command->newPassword || ! $command->confirmPassword) {
            $errors['_form'][] = __('It is necessary to fill in all fields');
        }

        if (! $errors && $isSelf && ! $this->hasher->verify($command->oldPassword, $profileUser->password)) {
            $errors['oldpass'][] = __('Old password entered incorrectly');
        }

        if ($command->newPassword !== $command->confirmPassword) {
            $errors['newconf'][] = __('The password confirmation you entered is wrong');
        }

        // The length registration and the panel ask for.
        if (! $errors && mb_strlen($command->newPassword) < 6) {
            $errors['newpass'][] = __('The password must contain at least 6 characters');
        }

        if ($errors) {
            throw new ChangePasswordException($errors);
        }

        $this->profileUserRepository->updatePassword($profileUser->id, $this->hasher->hash($command->newPassword));
        // The owner changing their own password and an administrator changing it for them are the
        // same row here, told apart by the actor the logger fills in.
        $this->eventLogger->log(AuthEventType::PasswordChanged, $profileUser->id);
    }
}
