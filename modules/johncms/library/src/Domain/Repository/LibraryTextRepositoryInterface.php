<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Johncms\Modules\Library\Domain\Enums\ArticleListSort;
use Johncms\Modules\Library\Domain\Enums\ArticleListStatus;
use Johncms\Modules\Library\Domain\Models\LibraryText;

interface LibraryTextRepositoryInterface
{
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

    /** The published articles the account added. */
    public function countPublishedByAuthor(int $userId): int;

    /**
     * The same articles, the newest first. Of their texts only the start is read, as "beginning".
     *
     * @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText>
     */
    public function getPublishedByAuthor(int $userId, int $limit): Collection;

    public function countNew(): int;

    /** The queue of the moderators; the articles they have hidden are not in it. */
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

    /**
     * The articles the list of the panel shows, by their title or number.
     *
     * @param list<int>|null $sectionIds The sections the list is narrowed to; null for all of them.
     */
    public function countForPanel(string $search, ?array $sectionIds, ArticleListStatus $status): int;

    /**
     * The same articles without their texts, in the asked order; those equal in it go the newest first.
     *
     * @param list<int>|null $sectionIds
     * @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText>
     */
    public function getForPanel(
        string $search,
        ?array $sectionIds,
        ArticleListStatus $status,
        ArticleListSort $sort,
        SortDirection $direction,
        int $limit,
        int $offset,
    ): Collection;

    /**
     * The given articles without their texts, by title.
     *
     * @param list<int> $ids
     * @return Collection<int, \Johncms\Modules\Library\Domain\Models\LibraryText>
     */
    public function findManyForPanel(array $ids): Collection;

    /** @param array<string, mixed> $fields */
    public function create(array $fields): LibraryText;

    /** @param array<string, mixed> $fields */
    public function update(LibraryText $article, array $fields): void;

    /** Shows the article to the readers or hides it from them; either way it leaves the queue of the moderators. */
    public function setPublished(int $id, bool $published): void;

    /** @param list<int> $ids */
    public function setPublishedMany(array $ids, bool $published): void;

    /**
     * Puts the articles into another section.
     *
     * @param list<int> $ids
     */
    public function moveMany(array $ids, int $sectionId): void;

    public function publishAllAwaiting(): void;

    /**
     * Deletes the articles with their tags and votes.
     *
     * @param list<int> $ids
     */
    public function deleteMany(array $ids): void;

    /** Change the number of comments of the article by the delta, never below zero, in one statement. */
    public function changeCommentCount(int $id, int $delta): void;

    /**
     * The articles the readers do not see: waiting for a moderator or hidden by one.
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
