<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Johncms\Http\HttpClientFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Component\HttpClient\NativeHttpClient;

#[RequiresPhpExtension('curl')]
final class HttpClientFactoryTest extends TestCase
{
    public function testCurlIsUsedWhereItWorks(): void
    {
        self::assertSame(CurlHttpClient::class, $this->clientWithout(''));
    }

    public function testAHostingThatDisabledAFunctionOfCurlGetsTheNativeClient(): void
    {
        self::assertSame(NativeHttpClient::class, $this->clientWithout('curl_multi_exec'));
    }

    /** Functions are disabled when PHP starts, so the factory is asked in a process of its own. */
    private function clientWithout(string $functions): string
    {
        $code = sprintf(
            'require %s; echo %s::create()::class;',
            var_export(ROOT_PATH . 'vendor/autoload.php', true),
            '\\' . HttpClientFactory::class
        );
        exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-d', 'disable_functions=' . $functions, '-r', $code])), $output);

        return implode("\n", $output);
    }
}
