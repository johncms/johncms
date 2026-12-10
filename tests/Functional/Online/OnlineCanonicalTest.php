<?php

declare(strict_types=1);

namespace Tests\Functional\Online;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;

/**
 * The public lists of who is online name their path with the slash and nothing else.
 */
final class OnlineCanonicalTest extends FunctionalTestCase
{
    public function testTheListsNameTheirPath(): void
    {
        self::assertStringEndsWith('/online/', $this->canonical('/online/?utm_source=campaign'));
        self::assertStringEndsWith('/online/history/', $this->canonical('/online/history/?utm_source=campaign'));
    }

    private function canonical(string $uri): string
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return (string) HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR)
            ->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }
}
