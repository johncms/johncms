<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\DTO;

use Twig\Markup;

/**
 * The post an answer was written to, as the answer recalls it. A hidden one is recalled only as
 * deleted to whoever may not see it: without its author, its words or a link.
 */
final readonly class PostReplyDTO
{
    /**
     * @param string  $authorName The name the post was written under; empty when it is hidden from the visitor.
     * @param ?Markup $excerpt    The start of its own words, the smilies drawn; null when it holds none, is hidden from the visitor or the answer quotes it.
     * @param ?string $url        The permanent address of the post; null when it is hidden from the visitor.
     */
    public function __construct(
        public int $id,
        public string $authorName,
        public ?Markup $excerpt,
        public ?string $url,
    ) {
    }

    public function isHidden(): bool
    {
        return $this->url === null;
    }
}
