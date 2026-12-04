<?php

declare(strict_types=1);

namespace Johncms\Comments;

use Johncms\Auth\Identity;

/**
 * Who may read the discussion of an object, asked for somebody other than the current visitor:
 * a member named in a comment is told of it only when they may read it.
 *
 * A kind of object that does not implement it tells nobody of the mentions in its comments.
 */
interface CommentAudienceInterface
{
    public function visibleTo(Identity $identity, int $id): bool;
}
