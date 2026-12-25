<?php

declare(strict_types=1);

namespace Johncms\Reactions\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Johncms\Reactions\Domain\Reaction;
use Johncms\Reactions\Domain\ReactionRepositoryInterface;

final readonly class EloquentReactionRepository implements ReactionRepositoryInterface
{
    public function findOwnForUpdate(string $subjectType, int $subjectId, int $userId): ?string
    {
        $code = $this->own($subjectType, $subjectId, $userId)->toBase()->lockForUpdate()->value('reaction');

        return $code === null ? null : (string) $code;
    }

    public function countKindsForUpdate(string $subjectType, int $subjectId): array
    {
        $rows = Reaction::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->toBase()
            ->selectRaw('reaction, COUNT(*) AS held')
            ->groupBy('reaction')
            ->lockForUpdate()
            ->get();

        $kinds = [];
        foreach ($rows as $row) {
            $kinds[(string) $row->reaction] = (int) $row->held;
        }

        return $kinds;
    }

    public function add(string $subjectType, int $subjectId, int $userId, string $reaction, string $createdAt, ?int $ownerId): void
    {
        Reaction::query()->create([
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'user_id'      => $userId,
            'reaction'     => $reaction,
            'owner_id'     => $ownerId,
            'created_at'   => $createdAt,
        ]);
    }

    public function getReactorIdsBySubjects(string $subjectType, array $subjectIds, array $codes): array
    {
        if ($subjectIds === [] || $codes === []) {
            return [];
        }

        $rows = Reaction::query()
            ->toBase()
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $subjectIds)
            ->whereIn('reaction', $codes)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['subject_id', 'reaction', 'user_id']);

        $ids = [];
        foreach ($rows as $row) {
            $ids[(int) $row->subject_id][(string) $row->reaction][] = (int) $row->user_id;
        }

        return $ids;
    }

    public function countReceived(int $ownerId, array $codes): int
    {
        if ($codes === []) {
            return 0;
        }

        return Reaction::query()
            ->toBase()
            ->where('owner_id', $ownerId)
            ->where('user_id', '<>', $ownerId)
            ->whereIn('reaction', $codes)
            ->count();
    }

    public function change(string $subjectType, int $subjectId, int $userId, string $reaction, string $createdAt): void
    {
        $this->own($subjectType, $subjectId, $userId)->update(['reaction' => $reaction, 'created_at' => $createdAt]);
    }

    public function remove(string $subjectType, int $subjectId, int $userId): void
    {
        $this->own($subjectType, $subjectId, $userId)->delete();
    }

    public function countBySubjects(string $subjectType, array $subjectIds, array $codes): array
    {
        if ($subjectIds === [] || $codes === []) {
            return [];
        }

        $rows = Reaction::query()
            ->toBase()
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $subjectIds)
            ->whereIn('reaction', $codes)
            ->groupBy('subject_id', 'reaction')
            ->selectRaw('subject_id, reaction, COUNT(*) AS total')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->subject_id][(string) $row->reaction] = (int) $row->total;
        }

        return $counts;
    }

    public function getOwnBySubjects(string $subjectType, array $subjectIds, int $userId): array
    {
        if ($subjectIds === []) {
            return [];
        }

        return Reaction::query()
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $subjectIds)
            ->where('user_id', $userId)
            ->pluck('reaction', 'subject_id')
            ->all();
    }

    public function getReactors(string $subjectType, int $subjectId, string $code, int $limit, int $offset): array
    {
        $rows = Reaction::query()
            ->toBase()
            ->leftJoin('users', 'users.id', '=', 'reactions.user_id')
            ->where('reactions.subject_type', $subjectType)
            ->where('reactions.subject_id', $subjectId)
            ->where('reactions.reaction', $code)
            ->orderByDesc('reactions.created_at')
            ->orderByDesc('reactions.id')
            ->limit($limit)
            ->offset($offset)
            ->get(['reactions.user_id', 'users.name']);

        $reactors = [];
        foreach ($rows as $row) {
            $reactors[] = ['user_id' => (int) $row->user_id, 'name' => (string) $row->name];
        }

        return $reactors;
    }

    public function countReactors(string $subjectType, int $subjectId, string $code): int
    {
        return Reaction::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('reaction', $code)
            ->count();
    }

    public function deleteForSubjects(string $subjectType, array $subjectIds): void
    {
        // A section of the forum goes with more posts than one query may name.
        foreach (array_chunk($subjectIds, 500) as $chunk) {
            Reaction::query()->where('subject_type', $subjectType)->whereIn('subject_id', $chunk)->delete();
        }
    }

    public function deleteForUser(int $userId): void
    {
        Reaction::query()->where('user_id', $userId)->delete();
    }

    /** @return Builder<Reaction> */
    private function own(string $subjectType, int $subjectId, int $userId): Builder
    {
        return Reaction::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('user_id', $userId);
    }
}
