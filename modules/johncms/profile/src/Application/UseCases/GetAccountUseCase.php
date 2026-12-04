<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Profile\Application\DTO\AccountDTO;
use Johncms\Utils\DateFormatterInterface;
use Johncms\View\Profile\AccountRowProviderInterface;

final readonly class GetAccountUseCase
{
    /** @param iterable<AccountRowProviderInterface> $accountRowProviders */
    public function __construct(
        private iterable $accountRowProviders,
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private GetProfileStatisticsUseCase $statistics,
        private DateFormatterInterface $dateFormatter,
        private StaffTitles $staffTitles,
    ) {
    }

    public function execute(): AccountDTO
    {
        $user = $this->currentUser->user();

        $extraRows = [];
        foreach ($this->accountRowProviders as $provider) {
            $row = $provider->accountRow();
            if ($row !== null) {
                $extraRows[] = $row;
            }
        }

        return new AccountDTO(
            userId: $user->id,
            displayName: $user->imname ?: $user->name,
            login: $user->name,
            staffTitle: $this->staffTitles->titleFor($user->id),
            registered: $this->dateFormatter->day($user->datereg),
            activity: $this->statistics->visibleActivity($user),
            extraRows: $extraRows,
            guestbookCount: $user->comm_count,
            newMessages: $this->dialogs->unreadCount($user->id),
        );
    }
}
