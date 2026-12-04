<?php

declare(strict_types=1);

namespace Tests\Support;

use Johncms\Users\Repository\UserRepositoryInterface;
use Johncms\Users\User;

/**
 * Hands out the users a test prepared in memory, so asking for the current profile needs no
 * schema.
 */
final class FakeUserRepository implements UserRepositoryInterface
{
    /** @var array<int, User> */
    private array $users = [];

    /**
     * @param list<User> $users Keyed by their own id.
     */
    public function __construct(array $users = [])
    {
        foreach ($users as $user) {
            $this->users[(int) $user->id] = $user;
        }
    }

    public function findMany(array $ids): array
    {
        return array_intersect_key($this->users, array_fill_keys($ids, true));
    }

    public function find(int $id): ?User
    {
        return $this->users[$id] ?? null;
    }

    public function findByNameLat(string $nameLat): ?User
    {
        return array_find($this->users, static fn (User $user): bool => $user->name_lat === $nameLat);
    }

    public function findManyByNameLat(array $namesLat): array
    {
        return array_values(array_filter($this->users, static fn (User $user): bool => in_array($user->name_lat, $namesLat, true)));
    }

    public function searchByNameLatPrefix(string $prefix, int $limit, array $exceptIds = []): array
    {
        $found = array_filter(
            $this->users,
            static fn (User $user): bool => $prefix !== '' && str_starts_with((string) $user->name_lat, $prefix) && ! in_array($user->id, $exceptIds, true),
        );

        return array_slice(array_values($found), 0, max(0, $limit));
    }

    public function findByName(string $name): ?User
    {
        return array_find($this->users, static fn (User $user): bool => $user->name === $name);
    }

    public function registerGuestbookPost(User $user): void
    {
    }
}
