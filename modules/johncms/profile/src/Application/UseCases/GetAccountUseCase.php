<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Profile\Application\DTO\AccountDTO;
use Johncms\View\Profile\AccountRowProviderInterface;

final readonly class GetAccountUseCase
{
    /** @param iterable<AccountRowProviderInterface> $accountRowProviders */
    public function __construct(
        private iterable $accountRowProviders,
        private ContactRepositoryInterface $contactRepository,
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
    ) {
    }

    public function execute(): AccountDTO
    {
        $userId = $this->currentUser->id();

        $extraRows = [];
        foreach ($this->accountRowProviders as $provider) {
            $row = $provider->accountRow();
            if ($row !== null) {
                $extraRows[] = $row;
            }
        }

        $counts = $this->dialogs->counts($userId);

        return new AccountDTO(
            userId: $userId,
            extraRows: $extraRows,
            guestbookCount: $this->currentUser->user()->comm_count,
            dialogs: $counts['dialogs'],
            newMessages: $counts['unread'],
            files: $counts['files'],
            contacts: $this->contactRepository->countContacts($userId),
            blockedContacts: $this->contactRepository->countBlocked($userId),
        );
    }
}
