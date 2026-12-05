<?php

declare(strict_types=1);

namespace Johncms\Notifications;

/**
 * The notifications the core writes for its own events, to whichever user they concern. Unlike
 * the model, it is not limited to the notifications of the current visitor.
 */
interface NotificationRepositoryInterface
{
    /**
     * @param array<string, mixed> $fields What the template of the event reads, as plain text.
     */
    public function create(string $module, string $eventType, int $userId, int $senderId, int $entityId, array $fields): void;

    /**
     * Every notification of the event about these entities, whoever it went to.
     *
     * @param list<int> $entityIds
     */
    public function deleteForEntities(string $module, string $eventType, array $entityIds): void;

    /**
     * Who of these users still has an unread notification of the module about this discussion
     * (the "thread" field of its event).
     *
     * @param list<int> $userIds
     * @return list<int>
     */
    public function unreadRecipientsOfThread(string $module, string $thread, array $userIds): array;

    /** Every notification of the module about this discussion (the "thread" field of its event). */
    public function deleteForThread(string $module, string $thread): void;

    /**
     * The notification of the event about the entity the user has not read yet, for an event that
     * gathers into one notification until it is read.
     */
    public function findUnread(string $module, string $eventType, int $entityId, int $userId): ?Notification;

    /**
     * Changes what the template of a notification reads, and brings it to the top of the list
     * when `$raise` says so.
     *
     * @param array<string, mixed> $fields
     */
    public function updateFields(int $id, array $fields, bool $raise): void;

    public function delete(int $id): void;
}
