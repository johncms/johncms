<?php

declare(strict_types=1);

namespace Johncms\Comments\Application\DTO;

use Johncms\Reactions\Application\DTO\ReactionBarDTO;
use Twig\Markup;

/** One comment as the discussion shows it to the current visitor. */
final readonly class CommentViewDTO
{
    /**
     * @param string                $createdAtIso       When it was written, ISO 8601 in UTC: the datetime attribute of its date.
     * @param CommentAuthorDTO|null $author             Null when the account is gone or was never known.
     * @param string                $authorName         The name it was written under.
     * @param string                $editedAt           Empty when it was never edited.
     * @param int                   $authorCommentCount Comments of the same author under the subject.
     * @param array{ip: string, ip_via_proxy: string, user_agent: string}|null $origin For the staff only.
     * @param CommentReplyDTO|null  $replyTo            The comment it answers; null when none, or when that one is gone.
     * @param ReactionBarDTO|null   $reactions          Null in a feed and while the reactions of the site are off.
     */
    public function __construct(
        public int $id,
        public Markup $text,
        public string $createdAt,
        public string $createdAtIso,
        public ?CommentAuthorDTO $author,
        public string $authorName,
        public string $editedAt,
        public string $editorName,
        public int $editCount,
        public bool $canEdit,
        public bool $canDelete,
        public int $authorCommentCount,
        public ?array $origin,
        public ?CommentReplyDTO $replyTo = null,
        public ?ReactionBarDTO $reactions = null,
    ) {
    }
}
