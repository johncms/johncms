<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\DTO;

/** Where a post is now for the visitor who asked: its topic and the page of it, at the post. */
final readonly class PostPlaceDTO
{
    public function __construct(
        public int $topicId,
        public string $url,
    ) {
    }
}
