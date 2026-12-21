<?php

declare(strict_types=1);

namespace Johncms\Comments\Application\DTO;

use Twig\Markup;

/** The comment an answer was written to, as the answer recalls it: who wrote it and how it began. */
final readonly class CommentReplyDTO
{
    /**
     * @param string  $authorName The name of the account, or the one the comment was written under.
     * @param ?Markup $excerpt    The start of its own words, the smilies drawn; null when it holds no words, a picture alone, or the answer quotes it.
     * @param string  $url        The permanent address of the comment: it finds the page it is on.
     */
    public function __construct(
        public int $id,
        public string $authorName,
        public ?Markup $excerpt,
        public string $url,
    ) {
    }
}
