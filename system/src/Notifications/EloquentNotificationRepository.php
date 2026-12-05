<?php

declare(strict_types=1);

namespace Johncms\Notifications;

use Carbon\Carbon;

final readonly class EloquentNotificationRepository implements NotificationRepositoryInterface
{
    public function create(string $module, string $eventType, int $userId, int $senderId, int $entityId, array $fields): void
    {
        Notification::query()->create([
            'module'     => $module,
            'event_type' => $eventType,
            'user_id'    => $userId,
            'sender_id'  => $senderId,
            'entity_id'  => $entityId,
            'fields'     => $fields,
        ]);
    }

    public function deleteForEntities(string $module, string $eventType, array $entityIds): void
    {
        foreach (array_chunk($entityIds, 500) as $chunk) {
            Notification::query()
                ->withoutGlobalScope('access')
                ->where('module', $module)
                ->where('event_type', $eventType)
                ->whereIn('entity_id', $chunk)
                ->delete();
        }
    }

    public function unreadRecipientsOfThread(string $module, string $thread, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return Notification::query()
            ->withoutGlobalScope('access')
            ->where('module', $module)
            ->whereIn('user_id', $userIds)
            ->whereNull('read_at')
            ->where('fields->thread', $thread)
            ->distinct()
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function deleteForThread(string $module, string $thread): void
    {
        Notification::query()
            ->withoutGlobalScope('access')
            ->where('module', $module)
            ->where('fields->thread', $thread)
            ->delete();
    }

    public function findUnread(string $module, string $eventType, int $entityId, int $userId): ?Notification
    {
        $found = Notification::query()
            ->withoutGlobalScope('access')
            ->where('module', $module)
            ->where('event_type', $eventType)
            ->where('entity_id', $entityId)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->orderByDesc('id')
            ->first();

        // The scope removed above leaves the static analysis with a query of plain rows.
        return $found instanceof Notification ? $found : null;
    }

    public function updateFields(int $id, array $fields, bool $raise): void
    {
        $changes = ['fields' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        if ($raise) {
            $changes['created_at'] = Carbon::now();
        }

        Notification::query()->withoutGlobalScope('access')->whereKey($id)->toBase()->update($changes);
    }

    public function delete(int $id): void
    {
        Notification::query()->withoutGlobalScope('access')->whereKey($id)->delete();
    }
}
