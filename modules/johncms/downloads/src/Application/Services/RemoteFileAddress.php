<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

/**
 * Whether the server may fetch a file from an address a moderator typed: only over HTTP(S), and
 * never from the server's own network, so that the form cannot reach what is not public.
 */
final readonly class RemoteFileAddress
{
    public function isAllowed(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false || ! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = gethostbyname((string) parse_url($url, PHP_URL_HOST));

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
