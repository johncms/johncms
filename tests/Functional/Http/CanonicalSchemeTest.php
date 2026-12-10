<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;

/**
 * The canonical of every page takes the site address from one place, so a site whose setting
 * still says http:// names its pages over https alike once a request arrives over TLS.
 */
final class CanonicalSchemeTest extends FunctionalTestCase
{
    public function testThePagesAgreeOnTheScheme(): void
    {
        $this->withConfig(['johncms' => ['homeurl' => 'http://example.com']], function (): void {
            foreach (['/' => '/', '/forum/' => '/forum/', '/contacts/' => '/contacts/', '/help/' => '/help/'] as $uri => $path) {
                $response = $this->handleRequest('https://example.com' . $uri);
                self::assertSame(200, $response->getStatusCode(), $uri);
                $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

                self::assertSame('https://example.com' . $path, $page->querySelector('link[rel="canonical"]')?->getAttribute('href'), $uri);
            }
        });
    }
}
