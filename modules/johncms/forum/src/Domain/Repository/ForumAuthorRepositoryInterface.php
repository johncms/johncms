<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Domain\Repository;

/** What the forum keeps about its authors in their accounts. */
interface ForumAuthorRepositoryInterface
{
    /**
     * Writes how many visible posts each of the accounts has.
     *
     * @param array<int, int> $counts By the id of the account.
     */
    public function savePostCounts(array $counts): void;
}
