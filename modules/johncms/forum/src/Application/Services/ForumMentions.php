<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Identity;
use Johncms\Mentions\MentionNotifier;
use Johncms\Mentions\MentionPlace;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;

/**
 * The mentions of the forum: a post tells the members it names, and a deleted post or topic
 * takes that back.
 *
 * Whoever may not read the forum, or a hidden topic or post, learns nothing of it from a notification.
 */
final readonly class ForumMentions
{
    public const string EVENT = 'forum_post';

    public function __construct(
        private MentionNotifier $notifier,
        private AccessCheckerInterface $access,
    ) {
    }

    /**
     * @param string    $previousHtml The text before an edit: only the people it adds are told.
     * @param list<int> $alreadyTold  Members told of the post otherwise (the author it answers).
     * @param bool      $postHidden   The post itself is hidden: a moderator edits it.
     */
    public function posted(
        ForumTopic $topic,
        int $postId,
        string $html,
        string $previousHtml = '',
        array $alreadyTold = [],
        bool $postHidden = false,
    ): void {
        $hidden = $postHidden || (bool) $topic->deleted;

        $this->notifier->notify(
            place: new MentionPlace(
                event: self::EVENT,
                entityId: $postId,
                title: (string) $topic->name,
                url: '/forum/post/' . $postId . '/',
                thread: self::thread($topic->id),
                visibleTo: fn (Identity $identity): bool => $this->access->allowsFor($identity, ForumPermissions::VIEW)
                    && (! $hidden || $this->access->allowsFor($identity, ForumPermissions::DELETED_VIEW)),
            ),
            html: $html,
            previousHtml: $previousHtml,
            alreadyTold: $alreadyTold,
        );
    }

    /** @param list<int> $postIds */
    public function postsDeleted(array $postIds): void
    {
        $this->notifier->withdrawn(self::EVENT, $postIds);
    }

    public function topicDeleted(int $topicId): void
    {
        $this->notifier->withdrawnFromThread(self::thread($topicId));
    }

    private static function thread(int $topicId): string
    {
        return 'forum_topic:' . $topicId;
    }
}
