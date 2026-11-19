<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Library\Domain\Models\LibraryText;

interface LibraryTextRepositoryInterface
{
    public function countTopByField(string $field): int;

    /** The published articles that have votes. */
    public function countTopByRating(): int;

    /**
     * The published articles with the most of the counter.
     *
     * @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText>
     */
    public function getTopByField(string $field, int $limit): Collection;

    /**
     * The published articles with the best average score.
     *
     * @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText>
     */
    public function getTopByRating(int $limit): Collection;

    public function countNew(): int;

    /** The articles a moderator has not let through yet. */
    public function countAwaitingModeration(): int;

    /** @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText> */
    public function getNew(int $page, int $perPage): Collection;

    public function searchCount(string $query, bool $inTitle): int;

    /** @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText> */
    public function search(string $query, bool $inTitle, int $page, int $perPage): Collection;

    /**
     * The published articles, by the day they were added on each of the days starting at the given second.
     *
     * @return list<int> One number per day, oldest first.
     */
    public function countAddedByDay(int $start, int $days): array;

    public function findById(int $id): ?LibraryText;

    /** Change the number of comments of the article by the delta, never below zero, in one statement. */
    public function changeCommentCount(int $id, int $delta): void;

    /**
     * The articles waiting for a moderator.
     *
     * @return list<int>
     */
    public function getUnpublishedIds(): array;

    /**
     * The average score of each article, rounded down to half a star, and the number of votes.
     *
     * @param list<int> $ids
     * @return array<int, array{rate: float, votes: int}> Only the articles that have votes.
     */
    public function ratings(array $ids): array;
}
