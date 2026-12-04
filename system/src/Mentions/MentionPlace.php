<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Closure;
use Johncms\Auth\Identity;

/**
 * Where a text with mentions was written, as its module describes it.
 */
final readonly class MentionPlace
{
    /**
     * @param string                  $event     The kind of text (forum_post, comment, guestbook):
     *                                           the event of the notification, and what a deletion
     *                                           names to take the notifications back.
     * @param int                     $entityId  The id of the text itself.
     * @param string                  $title     What the place is called: the topic, the article.
     * @param string                  $url       Where the text is read.
     * @param string                  $thread    The discussion it belongs to (forum_topic:12):
     *                                           one unread mention per discussion is enough.
     * @param Closure(Identity): bool $visibleTo Whether somebody may read the text at all; nobody
     *                                           learns of a place closed to them.
     */
    public function __construct(
        public string $event,
        public int $entityId,
        public string $title,
        public string $url,
        public string $thread,
        public Closure $visibleTo,
    ) {
    }
}
