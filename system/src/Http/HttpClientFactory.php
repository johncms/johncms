<?php

declare(strict_types=1);

namespace Johncms\Http;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NativeHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Builds the client the CMS calls other services with: captchas, sign-in providers, mail APIs.
 *
 * Symfony takes cURL whenever the extension is loaded. Shared hostings leave it loaded and disable
 * some of its functions, and calling a disabled function is an Error no caller expects.
 */
final class HttpClientFactory
{
    /** What the cURL client of Symfony cannot send a request without. */
    private const array CURL_FUNCTIONS = [
        'curl_getinfo',
        'curl_init',
        'curl_multi_add_handle',
        'curl_multi_exec',
        'curl_multi_info_read',
        'curl_multi_init',
        'curl_multi_remove_handle',
        'curl_multi_select',
        'curl_multi_setopt',
        'curl_pause',
        'curl_setopt',
        'curl_setopt_array',
        'curl_version',
    ];

    public static function create(): HttpClientInterface
    {
        if (extension_loaded('curl') && ! array_all(self::CURL_FUNCTIONS, static fn (string $name): bool => function_exists($name))) {
            return new NativeHttpClient();
        }

        return HttpClient::create();
    }
}
