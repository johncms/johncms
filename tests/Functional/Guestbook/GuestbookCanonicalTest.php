<?php

declare(strict_types=1);

namespace Tests\Functional\Guestbook;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Each guestbook names its address with the page, and only the first page is for the index.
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

    public function testOnlyTheFirstPageWithEntriesIsIndexed(): void
    {
        self::assertSame('noindex,follow', $this->robots('/guestbook/'), 'An empty guestbook has nothing to index.');

        for ($index = 1; $index <= 11; $index++) {
            Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'Word ' . $index, 'time' => time() - $index]);
        }

        self::assertNull($this->robots('/guestbook/'));
        self::assertSame('noindex,follow', $this->robots('/guestbook/?page=2'), 'New entries move the ones of a later page.');
    }

    private function robots(string $uri): ?string
    {
        return $this->page($uri)->querySelector('meta[name="robots"]')?->getAttribute('content');
    }

    /** @param array<string, string> $cookies */
    private function canonical(string $uri, array $cookies = []): ?string
    {
        return $this->page($uri, $cookies)->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }

    /** @param array<string, string> $cookies */
    private function page(string $uri, array $cookies = []): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $cookies);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
