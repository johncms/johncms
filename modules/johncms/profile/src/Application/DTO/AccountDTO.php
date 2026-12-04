<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

use Johncms\View\Profile\AccountRow;

final readonly class AccountDTO
{
    /**
     * @param list<AccountRow> $extraRows
     * @param array{forum: ?int, guestbook: ?int, comments: int} $activity
     */
    public function __construct(
        public int $userId,
        public string $displayName,
        public string $login,
        public string $staffTitle,
        public string $registered,
        public array $activity,
        public array $extraRows,
        public int $guestbookCount,
        public int $newMessages,
    ) {
    }
}
