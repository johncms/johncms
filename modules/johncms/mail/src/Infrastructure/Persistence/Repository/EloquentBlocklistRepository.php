<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Mail\Domain\Models\BlockedUser;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;

final class EloquentBlocklistRepository implements BlocklistRepositoryInterface
{
    public function block(int $userId, int $blockedId): void
    {
        BlockedUser::query()->updateOrCreate(
            ['user_id' => $userId, 'from_id' => $blockedId],
            ['ban' => true, 'time' => time()],
        );
    }

    public function unblock(int $userId, int $blockedId): void
    {
        BlockedUser::query()
            ->where('user_id', $userId)
            ->where('from_id', $blockedId)
            ->delete();
    }

    public function isBlocked(int $userId, int $blockedId): bool
    {
        return BlockedUser::query()
            ->where('user_id', $userId)
            ->where('from_id', $blockedId)
            ->where('ban', 1)
            ->exists();
    }

    public function getList(int $userId): Collection
    {
        return BlockedUser::query()
            ->where('user_id', $userId)
            ->where('ban', 1)
            ->with('blockedUser')
            ->orderByDesc('time')
            ->get();
    }

    public function count(int $userId): int
    {
        return BlockedUser::query()
            ->where('user_id', $userId)
            ->where('ban', 1)
            ->count();
    }
}
