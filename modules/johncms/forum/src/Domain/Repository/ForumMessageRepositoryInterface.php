<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;

interface ForumMessageRepositoryInterface
{
    public function findById(int $id): ?ForumMessage;

    /** The raw text of the post, hidden or not, its row held until the transaction ends; null when it is gone. */
    public function findTextLocked(int $id): ?string;

    /** Whether the post, hidden or not, is still there; its row is held until the transaction ends. */
    public function lockExisting(int $id): bool;

    /**
     * The posts answers recall, hidden or not, by id: who wrote them, their text and whether they are hidden.
     *
     * @param list<int> $ids
     * @return array<int, ForumMessage>
     */
    public function getAnsweredByIds(array $ids): array;

    /**
     * Posts of the topics, hidden ones included.
     *
     * @param list<int> $topicIds
     * @return list<int>
     */
    public function getIdsByTopicIds(array $topicIds): array;

    public function deleteByTopicId(int $topicId): void;

    public function save(ForumMessage $message): void;

    public function findLastMessageByUser(int $userId): ?ForumMessage;

    public function findLastMessageInTopic(int $topicId, bool $includeDeleted): ?ForumMessage;

    public function findLastByTopicId(int $topicId, bool $includeDeleted): ?ForumMessage;

    public function findFirstByTopicId(int $topicId): ?ForumMessage;

    /**
     * The first post of a topic that is not deleted, whoever is looking: what a guest and a
     * search engine see first. Only its author, date and stored text are read.
     */
    public function findFirstVisibleByTopicId(int $topicId): ?ForumMessage;

    /** The posts of an account a guest may read: neither they nor their topics are deleted. */
    public function countVisibleByAuthor(int $userId): int;

    /**
     * The same for several accounts at once; those without such posts are absent.
     *
     * @param list<int> $userIds
     * @return array<int, int> By the id of the account.
     */
    public function countVisibleByAuthors(array $userIds): array;

    /**
     * Who wrote in the topics, hidden posts included.
     *
     * @param list<int> $topicIds
     * @return list<int>
     */
    public function getAuthorIdsByTopicIds(array $topicIds): array;

    /**
     * Who wrote in the topics of the section, hidden ones included.
     *
     * @return list<int>
     */
    public function getAuthorIdsBySection(int $sectionId): array;

    /**
     * Who wrote the posts, hidden or not.
     *
     * @param int[] $ids
     * @return list<int>
     */
    public function getAuthorIdsByIds(array $ids): array;

    /**
     * The latest of these posts in each topic, the newest first, with their topics.
     *
     * @return iterable<ForumMessage>
     */
    public function getLatestVisibleByAuthor(int $userId, int $limit): iterable;

    /**
     * Count all messages of a topic (including deleted), optionally filtered by author.
     *
     * @param int[] $filterUserIds
     */
    public function countAllByTopicId(int $topicId, array $filterUserIds = []): int;

    /**
     * @param int[] $filterUserIds
     * @return Collection<int, ForumMessage>
     */
    public function getByTopicIdWithUsersAndFiles(
        int $topicId,
        bool $upfp,
        int $limit,
        int $offset,
        array $filterUserIds = [],
    ): Collection;

    public function countByTopicId(int $topicId, bool $includeDeleted): int;

    public function countByTopicIdWithComparison(
        int $topicId,
        int $messageId,
        bool $upfp,
        bool $includeDeleted,
        bool $strict,
    ): int;

    public function markDeletedById(int $messageId, string $deletedBy): void;

    public function restoreById(int $messageId, string $restoredBy): void;

    public function deleteById(int $messageId): void;

    /**
     * The ids among the given ones of the posts of the topic that are not hidden.
     *
     * @param int[] $ids
     * @return int[]
     */
    public function getVisibleIdsByTopic(int $topicId, array $ids): array;

    /**
     * @param int[] $ids
     */
    public function markDeletedByIds(array $ids, string $deletedBy): void;

    /**
     * @return array<array{user_id:int, user_name:string}>
     */
    public function getTopicCuratorCandidates(int $topicId): array;

    /**
     * @return array<int, array{user_id:int, user_name:string, count:int}>
     */
    public function getTopicAuthorFilterOptions(int $topicId): array;

    /**
     * The posts written on each of the days starting at the given second.
     *
     * @return list<int> One number per day, oldest first.
     */
    public function countPostedByDay(int $start, int $days): array;

    /**
     * The stored texts with the given words after a post, deleted posts included, by id.
     *
     * @return array<int, string>
     */
    public function getTextsContaining(string $words, int $afterId, int $limit): array;

    /** Replaces the text of a post unless it has been changed since it was read. */
    public function replaceText(int $id, string $from, string $to): bool;
}
