<?php

declare(strict_types=1);

namespace Johncms\Reactions\Domain;

interface ReactionRepositoryInterface
{
    /** The code the member put on the object, its row locked until the transaction ends. */
    public function findOwnForUpdate(string $subjectType, int $subjectId, int $userId): ?string;

    /**
     * How many members put each code on the object, its reactions locked until the transaction
     * ends: two members reacting to the object at once wait for each other here, before either
     * locks a row of their own.
     *
     * @return array<string, int>
     */
    public function countKindsForUpdate(string $subjectType, int $subjectId): array;

    /** @param int|null $ownerId Who wrote the object, for the reactions they got. */
    public function add(string $subjectType, int $subjectId, int $userId, string $reaction, string $createdAt, ?int $ownerId): void;

    public function change(string $subjectType, int $subjectId, int $userId, string $reaction, string $createdAt): void;

    public function remove(string $subjectType, int $subjectId, int $userId): void;

    /**
     * How many members put each of the codes on each of the objects.
     *
     * @param list<int>    $subjectIds
     * @param list<string> $codes
     * @return array<int, array<string, int>> By the id of the object, then by the code.
     */
    public function countBySubjects(string $subjectType, array $subjectIds, array $codes): array;

    /**
     * The code each object holds from the member; an object without one is missing.
     *
     * @param list<int> $subjectIds
     * @return array<int, string>
     */
    public function getOwnBySubjects(string $subjectType, array $subjectIds, int $userId): array;

    /**
     * Who put the code on the object, the latest first, with the names of their accounts.
     *
     * @return list<array{user_id: int, name: string}>
     */
    public function getReactors(string $subjectType, int $subjectId, string $code, int $limit, int $offset): array;

    public function countReactors(string $subjectType, int $subjectId, string $code): int;

    /** @param list<int> $subjectIds */
    public function deleteForSubjects(string $subjectType, array $subjectIds): void;

    public function deleteForUser(int $userId): void;

    /**
     * The members behind each reaction of the objects, the earliest first: for objects that hold
     * only a few, whose chips show faces instead of numbers.
     *
     * @param list<int>    $subjectIds
     * @param list<string> $codes
     * @return array<int, array<string, list<int>>> By the id of the object, then by the code.
     */
    public function getReactorIdsBySubjects(string $subjectType, array $subjectIds, array $codes): array;

    /**
     * Reactions of these kinds others put on what the member wrote.
     *
     * @param list<string> $codes
     */
    public function countReceived(int $ownerId, array $codes): int;
}
