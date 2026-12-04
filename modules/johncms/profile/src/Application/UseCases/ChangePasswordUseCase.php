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

/**
 * The signed-in member changes their own password. Somebody else's password is changed in the
 * panel, never here.
 */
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
        $user = $this->profileUserRepository->findById($this->currentUser->id());
        if ($user === null) {
            throw new ProfileNotFoundException();
        }

        $errors = [];
        if (! $command->oldPassword || ! $command->newPassword || ! $command->confirmPassword) {
            $errors['_form'][] = __('It is necessary to fill in all fields');
        }

        if (! $errors && ! $this->hasher->verify($command->oldPassword, $user->password)) {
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

        $this->profileUserRepository->updatePassword($user->id, $this->hasher->hash($command->newPassword));
        $this->eventLogger->log(AuthEventType::PasswordChanged, $user->id);
    }
}
