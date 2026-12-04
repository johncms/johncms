<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\PermissionResolver;
use Johncms\Auth\AuthMethod;
use Johncms\Auth\CurrentUser;
use Johncms\Auth\Identity;
use Johncms\Notifications\NotificationRepositoryInterface;
use Johncms\Security\HtmlSanitizerInterface;
use Johncms\Users\IgnoreListCheckerInterface;
use Johncms\Users\Repository\UserRepositoryInterface;
use Johncms\Users\User;

/**
 * Tells the people a text mentions that they were mentioned, and takes the word back when the
 * text is deleted.
 *
 * The work is bounded: a text without "@" costs nothing, and one with mentions costs a query
 * for the accounts and one insert per person told, of whom MentionGuard allows a handful.
 *
 * The author is never told of their own mention; nobody else is either when they ignore the
 * author, when they may not read the place, when a reply to them was already sent for the same
 * text, or when they have an unread mention from the same discussion. An account younger than
 * the configured hours and an author past the hourly limit tell nobody; their text is kept.
 */
final readonly class MentionNotifier
{
    public const string MODULE = 'mentions';

    /** Characters of the text the notification shows. */
    private const int EXCERPT_LENGTH = 200;

    public function __construct(
        private MentionParser $parser,
        private MentionLimits $limits,
        private MentionRateLimiter $rateLimiter,
        private CurrentUser $currentUser,
        private AccessCheckerInterface $access,
        private PermissionResolver $permissions,
        private UserRepositoryInterface $users,
        private IgnoreListCheckerInterface $ignoreList,
        private NotificationRepositoryInterface $notifications,
        private HtmlSanitizerInterface $sanitizer,
    ) {
    }

    /**
     * The current visitor wrote the text, or edited it from what it was: only the people the
     * edit adds are told.
     *
     * @param list<int> $alreadyTold Accounts told about this text otherwise (the answer to them).
     */
    public function notify(MentionPlace $place, string $html, string $previousHtml = '', array $alreadyTold = []): void
    {
        $logins = array_values(array_diff($this->parser->logins($html), $this->parser->logins($previousHtml)));
        if ($logins === [] || $this->currentUser->isGuest()) {
            return;
        }

        $author = $this->currentUser->user();
        $unlimited = $this->access->allows(CorePermissions::MENTIONS_UNLIMITED);
        if (! $unlimited && ! $this->oldEnough($author)) {
            return;
        }

        $recipients = $this->recipients($place, $logins, $author, $alreadyTold);
        if ($recipients === []) {
            return;
        }

        $allowed = $unlimited
            ? count($recipients)
            : $this->rateLimiter->take($author->id, count($recipients), $this->limits->perHour());

        $fields = [
            'user_name'   => $author->name,
            'place_title' => $place->title,
            'url'         => $place->url,
            'message'     => $this->excerpt($html),
            'thread'      => $place->thread,
        ];
        foreach (array_slice($recipients, 0, $allowed) as $recipient) {
            $this->notifications->create(
                module: self::MODULE,
                eventType: $place->event,
                userId: $recipient,
                senderId: $author->id,
                entityId: $place->entityId,
                fields: $fields,
            );
        }
    }

    /**
     * The texts are gone: so are the notifications of their mentions.
     *
     * @param list<int> $entityIds
     */
    public function withdrawn(string $event, array $entityIds): void
    {
        if ($entityIds !== []) {
            $this->notifications->deleteForEntities(self::MODULE, $event, $entityIds);
        }
    }

    /** The whole discussion is gone: a topic deleted with its posts. */
    public function withdrawnFromThread(string $thread): void
    {
        $this->notifications->deleteForThread(self::MODULE, $thread);
    }

    /**
     * @param list<string> $logins
     * @param list<int>    $alreadyTold
     * @return list<int>
     */
    private function recipients(MentionPlace $place, array $logins, User $author, array $alreadyTold): array
    {
        $recipients = [];
        foreach ($this->users->findManyByNameLat($logins) as $user) {
            if (
                $user->id === $author->id
                || ! $user->preg
                || ! $user->set_user->mentions
                || in_array($user->id, $alreadyTold, true)
                || $this->ignoreList->isBlockedBy($user->id, $author->id)
                || ! ($place->visibleTo)($this->identityOf($user->id))
            ) {
                continue;
            }

            $recipients[] = $user->id;
        }

        if ($recipients === []) {
            return [];
        }

        $waiting = $this->notifications->unreadRecipientsOfThread(self::MODULE, $place->thread, $recipients);

        return array_values(array_diff($recipients, $waiting));
    }

    private function oldEnough(User $author): bool
    {
        $hours = $this->limits->minAccountAgeHours();

        return $hours === 0 || $author->datereg <= time() - $hours * 3600;
    }

    private function identityOf(int $userId): Identity
    {
        return $this->permissions->resolve(new Identity(userId: $userId, method: AuthMethod::Session));
    }

    private function excerpt(string $html): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $this->sanitizer->toPlainText($html)) ?? '');

        return mb_strlen($text) > self::EXCERPT_LENGTH ? mb_substr($text, 0, self::EXCERPT_LENGTH) . '…' : $text;
    }
}
