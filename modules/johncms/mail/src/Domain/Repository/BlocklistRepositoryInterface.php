<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Mail\Domain\Models\BlockedUser;

/** The users each member keeps from writing to them. */
interface BlocklistRepositoryInterface
{
    public function block(int $userId, int $blockedId): void;

    public function unblock(int $userId, int $blockedId): void;

    /** Whether the user has the other one in the blacklist. */
    public function isBlocked(int $userId, int $blockedId): bool;

    /**
     * The blacklist of the user, the latest blocked first.
     *
     * @return Collection<int, BlockedUser>
     */
    public function getList(int $userId): Collection;

    public function count(int $userId): int;
}
