<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Reactions;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Reactions\ReactionSubjectDTO;
use Johncms\Reactions\ReactionSubjectInterface;

/**
 * A post of the forum as its reactions see it. A hidden post or one of a hidden topic is seen by
 * those who see the hidden ones; nobody reacts to it, nor to a post of a closed topic.
 */
final readonly class ForumPostReactionSubject implements ReactionSubjectInterface
{
    public const string TYPE = 'forum_post';

    /** The bans that close the forum: of the whole site and of the forum. */
    public const array BANS = [1, 11];

    public function __construct(
        private ForumMessageRepositoryInterface $messages,
        private AccessCheckerInterface $access,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function find(int $id): ?ReactionSubjectDTO
    {
        if (! $this->access->allows(ForumPermissions::VIEW)) {
            return null;
        }

        // The repository leaves the hidden posts out for those who may not see them.
        $message = $this->messages->findById($id);
        $topic = $message?->topic;
        if ($message === null || $topic === null || ($topic->deleted && ! $this->access->allows(ForumPermissions::DELETED_VIEW))) {
            return null;
        }

        return new ReactionSubjectDTO(
            type: self::TYPE,
            id: $message->id,
            ownerId: $message->user_id > 0 ? (int) $message->user_id : null,
            open: self::takesReactions($message, $topic),
            bans: self::BANS,
            title: (string) $topic->name,
            url: '/forum/post/' . $message->id . '/',
        );
    }

    public static function takesReactions(ForumMessage $message, ForumTopic $topic): bool
    {
        return ! $message->deleted && ! $topic->deleted && ! $topic->closed;
    }
}
