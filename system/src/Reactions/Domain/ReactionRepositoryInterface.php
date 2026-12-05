<?php

declare(strict_types=1);

namespace Johncms\Reactions\Domain;

interface ReactionRepositoryInterface
{
    /** The code the member put on the object, its row locked until the transaction ends. */
    public function findOwnForUpdate(string $subjectType, int $subjectId, int $userId): ?string;

    /**
     * The codes of the reactions the object holds, a row each, locked until the transaction
     * ends: two members putting a new kind at once wait for each other.
     *
     * @return list<string>
     */
    public function getCodesForUpdate(string $subjectType, int $subjectId): array;

    public function add(string $subjectType, int $subjectId, int $userId, string $reaction, string $createdAt): void;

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
}
