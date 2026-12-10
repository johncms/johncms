<?php

declare(strict_types=1);

namespace Tests\Functional\Help;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The public pages of the help name their own address; the pages of a signed-in user name none,
 * since no search engine sees them.
 */
final class HelpCanonicalTest extends FunctionalTestCase
{
    public function testThePublicPagesNameTheirPath(): void
    {
        self::assertStringEndsWith('/help/', $this->canonical('/help/?utm_source=campaign'));
        self::assertStringEndsWith('/help/forum/', $this->canonical('/help/forum/?utm_source=campaign'));
        self::assertStringEndsWith('/help/smilies/', $this->canonical('/help/smilies/?utm_source=campaign'));
        self::assertStringEndsWith('/help/smilies/animals/', $this->canonical('/help/smilies/animals/?utm_source=campaign'));
        self::assertStringEndsWith('/help/avatars/', $this->canonical('/help/avatars/?utm_source=campaign'));
        self::assertStringEndsWith('/help/avatars/10/', $this->canonical('/help/avatars/10/?utm_source=campaign'));
    }

    public function testThePagesOfASignedInUserNameNoAddress(): void
    {
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        foreach (['/help/smilies/my/', '/help/smilies/admin/', '/help/avatars/10/set/1001/'] as $uri) {
            $response = $this->handleRequest($uri, cookies: $cookies);
            self::assertSame(200, $response->getStatusCode(), $uri);
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            self::assertNull($page->querySelector('link[rel="canonical"]'), $uri);
        }
    }

    private function canonical(string $uri): string
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        return (string) $page->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }
}
