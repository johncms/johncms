<?php

declare(strict_types=1);

namespace Johncms\Http;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A private image representation always revalidated against the current access rule. */
final class PrivateImageResponse extends StreamedResponse
{
    public function sendHeaders(?int $statusCode = null): static
    {
        header_remove('Cache-Control');

        return parent::sendHeaders($statusCode);
    }
}
