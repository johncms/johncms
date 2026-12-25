<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Infrastructure\Persistence\Repository;

use Johncms\Modules\Forum\Domain\Repository\ForumAuthorRepositoryInterface;
use Johncms\Users\User;

final class ForumAuthorRepository implements ForumAuthorRepositoryInterface
{
    public function savePostCounts(array $counts): void
    {
        $stored = User::query()->whereKey(array_keys($counts))->orderBy('id')->pluck('postforum', 'id')->all();

        // The accounts that share a figure go in one query.
        $changed = [];
        foreach ($stored as $userId => $count) {
            if ((int) $count !== $counts[$userId]) {
                $changed[$counts[$userId]][] = $userId;
            }
        }

        foreach ($changed as $count => $userIds) {
            User::query()->whereKey($userIds)->update(['postforum' => $count]);
        }
    }
}
