<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\MailMessageRepositoryInterface;
use Johncms\Modules\Profile\Application\DTO\AccountDTO;
use Johncms\View\Profile\AccountRowProviderInterface;

final readonly class GetAccountUseCase
{
    /** @param iterable<AccountRowProviderInterface> $accountRowProviders */
    public function __construct(
        private iterable $accountRowProviders,
        private MailMessageRepositoryInterface $mailRepository,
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

        $chat = (bool) (config('mail')['chat_enabled'] ?? false);
        $counts = $chat ? $this->dialogs->counts($userId) : null;

        return new AccountDTO(
            userId: $userId,
            extraRows: $extraRows,
            guestbookCount: $this->currentUser->user()->comm_count,
            inbox: $counts['dialogs'] ?? $this->mailRepository->countInbox($userId),
            newMessages: $counts['unread'] ?? $this->mailRepository->countNewInbox($userId),
            outbox: $chat ? 0 : $this->mailRepository->countOutbox($userId),
            unreadSent: $chat ? 0 : $this->mailRepository->countNewOutbox($userId),
            files: $counts['files'] ?? $this->mailRepository->countAttachedFiles($userId),
            contacts: $this->contactRepository->countContacts($userId),
            blockedContacts: $this->contactRepository->countBlocked($userId),
            chatEnabled: $chat,
        );
    }
}
