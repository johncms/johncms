<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Application\Exceptions\ContactNotFoundException;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;

final readonly class DeleteContactUseCase
{
    public function __construct(
        private ContactRepositoryInterface $contactRepository,
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
    ) {
    }

    /**
     * Removes the contact and clears the conversation with them for the current user only; the
     * other participant keeps the history.
     */
    public function execute(int $contactId): void
    {
        $userId = $this->currentUser->id();
        if ($this->contactRepository->findContact($userId, $contactId) === null) {
            throw new ContactNotFoundException();
        }

        $dialogId = $this->dialogs->findDialogId($userId, $contactId);
        if ($dialogId !== null) {
            $this->dialogs->clear($dialogId, $userId);
        }
        $this->contactRepository->removeContact($userId, $contactId);
    }
}
