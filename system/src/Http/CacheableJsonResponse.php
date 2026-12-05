<?php

declare(strict_types=1);

namespace Johncms\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * A JSON answer that says itself how long the browser may keep it.
 *
 * PHP has already sent the Cache-Control of the session, and sendHeaders() appends a second one
 * rather than replace it: the browser would take the stricter of the two and ask again every
 * time. The one of the session is taken away first, as CachedImageResponse does.
 */
final class CacheableJsonResponse extends JsonResponse
{
    public function sendHeaders(?int $statusCode = null): static
    {
        header_remove('Cache-Control');

        return parent::sendHeaders($statusCode);
    }
}
