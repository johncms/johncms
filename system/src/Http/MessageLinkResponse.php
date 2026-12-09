<?php

declare(strict_types=1);

namespace Johncms\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The answer of a link to one message of a feed: a post of the forum, a comment, an entry of the
 * guestbook. The link stays the same for everybody, the page it leads to is counted for whoever
 * opens it, with the number of messages per page of their own.
 *
 * Moved permanently, so that a search engine keeps the page of the feed in its index rather
 * than the link, and gives it the weight of the links to the message. Never stored, so that the
 * browser asks again every time: the page depends on the visitor and moves as the feed grows.
 *
 * PHP has already sent the Cache-Control of the session, and sendHeaders() appends a second one
 * rather than replace it: the one of the session is taken away first, as CacheableJsonResponse does.
 */
final class MessageLinkResponse extends RedirectResponse
{
    /** Takes the page of the feed the message is on, with the anchor of the message. */
    public function __construct(string $url)
    {
        parent::__construct($url, 301, ['Cache-Control' => 'no-store, private']);
    }

    public function sendHeaders(?int $statusCode = null): static
    {
        header_remove('Cache-Control');

        return parent::sendHeaders($statusCode);
    }
}
