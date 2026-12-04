<?php

declare(strict_types=1);

namespace Johncms\Users\Repository;

use Johncms\Users\User;

class EloquentUserRepository implements UserRepositoryInterface
{
    public function findMany(array $ids): array
    {
        /** @var array<int, User> $users */
        $users = User::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
        return $users;
    }

    public function find(int $id): ?User
    {
        return User::query()->find($id);
    }

    public function registerGuestbookPost(User $user): void
    {
        User::query()
            ->where('id', $user->id)
            ->update(
                [
                    'postguest' => $user->postguest + 1,
                    'lastpost'  => time(),
                ]
            );
    }

    public function findByNameLat(string $nameLat): ?User
    {
        return User::query()->where('name_lat', '=', $nameLat)->first();
    }

    public function findManyByNameLat(array $namesLat): array
    {
        if ($namesLat === []) {
            return [];
        }

        /** @var list<User> $users */
        $users = User::query()->whereIn('name_lat', $namesLat)->get()->values()->all();

        return $users;
    }

    public function searchByNameLatPrefix(string $prefix, int $limit, array $exceptIds = []): array
    {
        if ($prefix === '' || $limit < 1) {
            return [];
        }

        /** @var list<User> $users */
        $users = User::query()
            ->where('name_lat', 'like', addcslashes($prefix, '%_\\') . '%')
            ->where('preg', 1)
            ->when($exceptIds !== [], static fn ($query) => $query->whereNotIn('id', $exceptIds))
            ->orderByRaw('name_lat = ? desc', [$prefix])
            ->orderByDesc('lastdate')
            ->limit($limit)
            ->get()
            ->values()
            ->all();

        return $users;
    }

    public function findByName(string $name): ?User
    {
        return User::query()->where('name', '=', $name)->first();
    }
}
