<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application;

use Johncms\Notifications\Notification;
use Johncms\Notifications\NotificationRepositoryInterface;
use Johncms\Reactions\ReactionDTO;
use Johncms\Reactions\ReactionSubjectDTO;
use Johncms\Users\Repository\UserRepositoryInterface;

/**
 * Tells the owner of an object who reacted to it, in one notification per object: the members who
 * react before the owner has read it join that one, and it rises to the top of the list. A member
 * who takes their reaction back leaves it, and a notification nobody is left in goes. Replacing a
 * reaction tells nobody anew; nor does reacting to one's own object.
 *
 * The owner turns it off in the settings of their notifications.
 */
final readonly class ReactionNotifier
{
    public const string MODULE = 'reactions';

    /** The setting of the owner, under notification_settings; on unless turned off. */
    public const string SETTING = 'reactions';

    /**
     * Members a notification names at most; the rest are only counted. Who is in it at all is
     * kept apart, by id, so a member who is no longer named can still take their reaction back.
     */
    private const int KEPT = 50;

    public function __construct(
        private NotificationRepositoryInterface $notifications,
        private UserRepositoryInterface $users,
    ) {
    }

    public function added(ReactionSubjectDTO $subject, int $userId, string $userName, ReactionDTO $reaction): void
    {
        $ownerId = $this->ownerToTell($subject, $userId);
        if ($ownerId === null) {
            return;
        }

        $existing = $this->notifications->findUnread(self::MODULE, $subject->type, $subject->id, $ownerId);
        if ($existing === null) {
            $this->notifications->create(
                self::MODULE,
                $subject->type,
                $ownerId,
                $userId,
                $subject->id,
                $this->fields($subject, [['id' => $userId, 'name' => $userName]], [$userId], 1, $reaction),
            );

            return;
        }

        $ids = self::idsOf($existing->fields);
        // A member already in it comes to the front without being counted twice.
        $count = (int) ($existing->fields['count'] ?? count($ids)) + (in_array($userId, $ids, true) ? 0 : 1);
        $ids = [$userId, ...array_values(array_diff($ids, [$userId]))];
        $members = [['id' => $userId, 'name' => $userName], ...$this->without((array) ($existing->fields['users'] ?? []), $userId)];

        $this->notifications->updateFields(
            $existing->id,
            $this->fields($subject, array_slice($members, 0, self::KEPT), $ids, $count, $reaction),
            raise: true,
        );
    }

    /** The member put another smiley: the notification shows it if they are in it, and says nothing new. */
    public function replaced(ReactionSubjectDTO $subject, int $userId, ReactionDTO $reaction): void
    {
        $existing = $this->unreadWith($subject, $userId);
        if ($existing !== null) {
            $this->notifications->updateFields($existing->id, ['picture' => $reaction->picture] + $existing->fields, raise: false);
        }
    }

    public function removed(ReactionSubjectDTO $subject, int $userId): void
    {
        $existing = $this->unreadWith($subject, $userId);
        if ($existing === null) {
            return;
        }

        $fields = $existing->fields;
        $ids = array_values(array_diff(self::idsOf($fields), [$userId]));
        $count = max(0, (int) ($fields['count'] ?? 1) - 1);
        if ($ids === [] || $count === 0) {
            $this->notifications->delete($existing->id);

            return;
        }

        // The named members are all gone, the others still are: the latest of them is named.
        $members = $this->without((array) ($fields['users'] ?? []), $userId);
        if ($members === []) {
            $members = [['id' => $ids[0], 'name' => (string) ($this->users->find($ids[0])?->name ?? '')]];
        }

        $this->notifications->updateFields($existing->id, ['users' => $members, 'ids' => $ids, 'count' => $count] + $fields, raise: false);
    }

    /**
     * The objects are deleted: so are the notifications about them.
     *
     * @param list<int> $subjectIds
     */
    public function subjectsDeleted(string $subjectType, array $subjectIds): void
    {
        $this->notifications->deleteForEntities(self::MODULE, $subjectType, $subjectIds);
    }

    private function ownerToTell(ReactionSubjectDTO $subject, int $userId): ?int
    {
        if ($subject->ownerId === null || $subject->ownerId === $userId) {
            return null;
        }

        $owner = $this->users->find($subject->ownerId);
        if ($owner === null) {
            return null;
        }

        $settings = (array) ($owner->notification_settings ?? []);
        if (! (bool) ($settings[self::SETTING] ?? true)) {
            return null;
        }

        return $owner->id;
    }

    /** The unread notification of the owner the member is in, if there is one. */
    private function unreadWith(ReactionSubjectDTO $subject, int $userId): ?Notification
    {
        if ($subject->ownerId === null) {
            return null;
        }

        $existing = $this->notifications->findUnread(self::MODULE, $subject->type, $subject->id, $subject->ownerId);
        if ($existing === null) {
            return null;
        }

        return in_array($userId, self::idsOf($existing->fields), true) ? $existing : null;
    }

    /**
     * Every member in the notification, the latest first; a notification written before the ids
     * were kept has only the named ones.
     *
     * @param array<array-key, mixed> $fields
     * @return list<int>
     */
    private static function idsOf(array $fields): array
    {
        $ids = $fields['ids'] ?? array_column((array) ($fields['users'] ?? []), 'id');

        return array_values(array_map(intval(...), (array) $ids));
    }

    /**
     * @param array<array-key, mixed> $members
     * @return list<array{id: int, name: string}>
     */
    private function without(array $members, int $userId): array
    {
        $left = [];
        foreach ($members as $member) {
            if (is_array($member) && (int) ($member['id'] ?? 0) !== $userId) {
                $left[] = ['id' => (int) $member['id'], 'name' => (string) ($member['name'] ?? '')];
            }
        }

        return $left;
    }

    /**
     * What the template of the event reads (config/notifications.global.php), as plain text.
     *
     * @param list<array{id: int, name: string}> $members The latest first, KEPT at most.
     * @param list<int>                          $ids     Every member in it, the latest first.
     * @return array<string, mixed>
     */
    private function fields(ReactionSubjectDTO $subject, array $members, array $ids, int $count, ReactionDTO $reaction): array
    {
        return [
            'users'       => $members,
            'ids'         => $ids,
            'count'       => $count,
            'picture'     => $reaction->picture,
            'place_title' => $subject->title,
            'url'         => $subject->url,
        ];
    }
}
