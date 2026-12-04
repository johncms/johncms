<?php

declare(strict_types=1);

namespace Johncms\Users\Repository;

use Johncms\Users\User;

interface UserRepositoryInterface
{
    /**
     * The user behind the id, or null when there is no such row.
     */
    public function find(int $id): ?User;

    /** @param list<int> $ids
     * @return array<int, User> Keyed by user ID.
     */
    public function findMany(array $ids): array;

    /**
     * Register a new guestbook post for the user: increment the postguest
     * counter and refresh the last post timestamp.
     */
    public function registerGuestbookPost(User $user): void;

    /**
     * The account signing in under this name (users.name_lat).
     */
    public function findByNameLat(string $nameLat): ?User;

    /**
     * The account with exactly this nickname. Nicknames are unique.
     */
    public function findByName(string $name): ?User;

    /**
     * The accounts holding these login names (users.name_lat); a name nobody holds is skipped.
     *
     * @param list<string> $namesLat
     * @return list<User>
     */
    public function findManyByNameLat(array $namesLat): array;

    /**
     * Confirmed members whose login starts with the prefix, for the suggestions of a mention: the
     * login itself first, then the latest seen.
     *
     * @param list<int> $exceptIds
     * @return list<User>
     */
    public function searchByNameLatPrefix(string $prefix, int $limit, array $exceptIds = []): array;
}
