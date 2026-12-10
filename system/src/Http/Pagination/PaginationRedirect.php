<?php

declare(strict_types=1);

namespace Johncms\Http\Pagination;

use Symfony\Component\HttpFoundation\Response;

/**
 * Where a request for a non-canonical page goes, and how long the answer holds.
 *
 * An explicit first page or a malformed value never becomes a page of its own, so it moves
 * permanently. A page past the end of the list may appear once the list grows, so it moves
 * only for now: a permanent redirect would stay in the browser cache after the page exists.
 */
final readonly class PaginationRedirect
{
    private function __construct(
        public string $url,
        public int $status,
    ) {
    }

    public static function permanent(string $url): self
    {
        return new self(url: $url, status: Response::HTTP_MOVED_PERMANENTLY);
    }

    public static function temporary(string $url): self
    {
        return new self(url: $url, status: Response::HTTP_FOUND);
    }
}
