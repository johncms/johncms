<?php

declare(strict_types=1);

namespace Johncms\Comments\Application;

use Johncms\Auth\Identity;
use Johncms\Comments\CommentAudienceInterface;
use Johncms\Comments\CommentSubjectDTO;
use Johncms\Comments\CommentSubjects;
use Johncms\Mentions\MentionNotifier;
use Johncms\Mentions\MentionPlace;

/**
 * The mentions in the comments: a comment tells the members it names, if they may read the
 * discussion, and a deleted comment takes that back.
 */
final readonly class CommentMentions
{
    public const string EVENT = 'comment';

    public function __construct(
        private MentionNotifier $notifier,
        private CommentSubjects $subjects,
    ) {
    }

    /**
     * @param string    $previousHtml The text before an edit: only the people it adds are told.
     * @param list<int> $alreadyTold  Members told of the comment otherwise (the author it answers).
     */
    public function written(CommentSubjectDTO $subject, int $commentId, string $html, string $previousHtml = '', array $alreadyTold = []): void
    {
        $audience = $this->subjects->get($subject->type);

        $this->notifier->notify(
            place: new MentionPlace(
                event: self::EVENT,
                entityId: $commentId,
                title: $subject->title,
                url: $subject->discussionUrl . '/comment/' . $commentId,
                thread: 'comment:' . $subject->type . ':' . $subject->id,
                visibleTo: static fn (Identity $identity): bool => $audience instanceof CommentAudienceInterface
                    && $audience->visibleTo($identity, $subject->id),
            ),
            html: $html,
            previousHtml: $previousHtml,
            alreadyTold: $alreadyTold,
        );
    }

    /** @param list<int> $commentIds */
    public function withdrawn(array $commentIds): void
    {
        if ($commentIds === []) {
            return;
        }

        $this->notifier->withdrawn(self::EVENT, $commentIds);
    }
}
