<?php

declare(strict_types=1);

namespace Johncms\Comments\Application;

use Johncms\Comments\CommentSubjects;
use Johncms\Comments\Domain\CommentRepositoryInterface;
use Johncms\Reactions\ReactionSubjectDTO;
use Johncms\Reactions\ReactionSubjectInterface;

/**
 * A comment of the core, under the object of any module, as its reactions see it. Whoever sees the
 * discussion sees the reactions of its comments; they are put while it takes comments, by those
 * its bans let write there.
 */
final readonly class CommentReactionSubject implements ReactionSubjectInterface
{
    public const string TYPE = 'comment';

    public function __construct(
        private CommentRepositoryInterface $comments,
        private CommentSubjects $subjects,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function find(int $id): ?ReactionSubjectDTO
    {
        $comment = $this->comments->getByIds([$id])[$id] ?? null;
        // The module of the discussion answers whether the current visitor may see it.
        $discussion = $comment === null ? null : $this->subjects->get($comment->subject_type)?->find($comment->subject_id);
        if ($comment === null || $discussion === null) {
            return null;
        }

        return new ReactionSubjectDTO(
            type: self::TYPE,
            id: $comment->id,
            ownerId: $comment->user_id > 0 ? $comment->user_id : null,
            open: $discussion->open,
            bans: $discussion->bans,
            title: $discussion->title,
            url: $discussion->discussionUrl . '/comment/' . $comment->id,
        );
    }
}
