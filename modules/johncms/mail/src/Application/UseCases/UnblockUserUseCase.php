<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;

final readonly class UnblockUserUseCase
{
    public function __construct(
        private BlocklistRepositoryInterface $blocklist,
        private CurrentUser $currentUser,
    ) {
    }

    /**
     * Unblock a user.
     *
     * @param int $userIdToUnblock User ID to unblock
     */
    public function execute(int $userIdToUnblock): void
    {
        $this->blocklist->unblock($this->currentUser->id(), $userIdToUnblock);
    }
}
