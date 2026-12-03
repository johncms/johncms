<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Johncms\Modules\Mail\Domain\DTO\RecipientDTO;
use Johncms\Modules\Mail\Domain\Repository\RecipientRepositoryInterface;
use Johncms\Users\User;

final class EloquentRecipientRepository implements RecipientRepositoryInterface
{
    public function find(int $id): ?RecipientDTO
    {
        $user = User::query()->find($id, ['id', 'name', 'lastdate']);

        return $user === null ? null : $this->map($user);
    }

    public function search(string $prefix, int $exceptUserId, int $limit): array
    {
        $pattern = strtr($prefix, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

        return User::query()
            ->where('id', '!=', $exceptUserId)
            ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'lastdate'])
            ->map($this->map(...))
            ->values()
            ->all();
    }

    private function map(object $user): RecipientDTO
    {
        return new RecipientDTO(id: (int) $user->id, name: (string) $user->name, lastSeen: (int) $user->lastdate);
    }
}
