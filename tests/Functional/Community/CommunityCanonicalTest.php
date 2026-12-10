<?php

declare(strict_types=1);

namespace Tests\Functional\Community;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;

/**
 * The pages of the community name one address each: the forum tab of the top is the top itself,
 * the search keeps its query.
 */
final class CommunityCanonicalTest extends FunctionalTestCase
{
    public function testTheListsNameTheirPath(): void
    {
        self::assertStringEndsWith('/community/', $this->canonical('/community/?utm_source=campaign'));
        self::assertStringEndsWith('/community/users/', $this->canonical('/community/users/?utm_source=campaign'));
        self::assertStringEndsWith('/community/administration/', $this->canonical('/community/administration/?utm_source=campaign'));
    }

    public function testTheForumTabOfTheTopIsTheTopItself(): void
    {
        self::assertStringEndsWith('/community/top/', $this->canonical('/community/top/forum/'));
        self::assertStringEndsWith('/community/top/', $this->canonical('/community/top/unknown/'));
        self::assertStringEndsWith('/community/top/guest/', $this->canonical('/community/top/guest/?utm_source=campaign'));
    }

    public function testTheSearchKeepsItsQueryAsTyped(): void
    {
        self::assertStringEndsWith('/community/search/', $this->canonical('/community/search/?utm_source=campaign'));
        // "Ada%41" typed into the form stays "Ada%41": the query is decoded once, by the request.
        self::assertStringEndsWith('/community/search/?search=Ada%2541', $this->canonical('/community/search/?search=Ada%2541&utm_source=campaign'));
    }

    private function canonical(string $uri): string
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        return (string) $page->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }
}
