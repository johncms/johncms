<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

use Johncms\View\Profile\AccountRow;

final readonly class AccountDTO
{
    /** @param list<AccountRow> $extraRows */
    public function __construct(
        public int $userId,
        public array $extraRows,
        public int $guestbookCount,
        public int $inbox,
        public int $newMessages,
        public int $outbox,
        public int $unreadSent,
        public int $files,
        public int $contacts,
        public int $blockedContacts,
        public bool $chatEnabled,
    ) {
    }
}
