<?php

declare(strict_types=1);

namespace Tests\Functional\Guestbook;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Each guestbook names its address with the page.
 */
final class GuestbookCanonicalTest extends FunctionalTestCase
{
    public function testThePublicGuestbookKeepsItsPage(): void
    {
        for ($index = 1; $index <= 11; $index++) {
            Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'Word ' . $index, 'time' => time() - $index]);
        }

        self::assertStringEndsWith('/guestbook/', (string) $this->canonical('/guestbook/?utm_source=campaign'));
        self::assertStringEndsWith('/guestbook/?page=2', (string) $this->canonical('/guestbook/?page=2&utm_source=campaign'));
    }

    public function testTheClubOfTheStaffNamesItsAddress(): void
    {
        self::assertStringEndsWith('/admin-club/', (string) $this->canonical('/admin-club/?utm_source=campaign', $this->actingAs(FunctionalUserFactory::createSupervisor())));
    }

    /** @param array<string, string> $cookies */
    private function canonical(string $uri, array $cookies = []): ?string
    {
        $response = $this->handleRequest($uri, cookies: $cookies);
        self::assertSame(200, $response->getStatusCode(), $uri);
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        return $page->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }
}
