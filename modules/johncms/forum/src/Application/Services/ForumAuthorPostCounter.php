<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Modules\Forum\Domain\Repository\ForumAuthorRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;

/**
 * Keeps users.postforum: how many posts of a member the readers of the forum see now.
 *
 * The figure is counted anew for the authors a change touches instead of being moved up and down,
 * so it cannot drift away from the posts. It goes in batches: a section deleted with its topics
 * may hold the posts of thousands of authors.
 */
final readonly class ForumAuthorPostCounter
{
    private const int BATCH = 500;

    public function __construct(
        private ForumMessageRepositoryInterface $messages,
        private ForumAuthorRepositoryInterface $authors,
    ) {
    }

    /**
     * @param list<int> $userIds
     */
    public function recalculate(array $userIds): void
    {
        $userIds = array_values(array_unique($userIds));
        // The same order everywhere, so that two runs over the same authors do not lock each other.
        sort($userIds);

        foreach (array_chunk($userIds, self::BATCH) as $batch) {
            $this->authors->savePostCounts($this->messages->countVisibleByAuthors($batch) + array_fill_keys($batch, 0));
        }
    }
}
