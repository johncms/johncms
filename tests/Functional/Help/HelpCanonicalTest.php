<?php

declare(strict_types=1);

namespace Tests\Functional\Help;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\AvatarCatalogFixture;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

/**
 * The public pages of the help name their own address; the pages of a signed-in user name none,
 * since no search engine sees them.
 */
final class HelpCanonicalTest extends FunctionalTestCase
{
    private AvatarCatalogFixture $avatars;

    protected function setUp(): void
    {
        parent::setUp();
        $this->avatars = new AvatarCatalogFixture($this->container());
    }

    protected function tearDown(): void
    {
        $this->avatars->cleanUp();
        parent::tearDown();
    }

    public function testThePublicPagesNameTheirPath(): void
    {
        self::assertStringEndsWith('/help/', $this->canonical('/help/?utm_source=campaign'));
        self::assertStringEndsWith('/help/forum/', $this->canonical('/help/forum/?utm_source=campaign'));
        self::assertStringEndsWith('/help/smilies/', $this->canonical('/help/smilies/?utm_source=campaign'));
        $smilies = '/help/smilies/' . (new SmileyFixture($this->container()))->set('Animals', [':cat:'])->id . '/';
        self::assertStringEndsWith($smilies, $this->canonical($smilies . '?utm_source=campaign'));
        self::assertStringEndsWith('/help/avatars/', $this->canonical('/help/avatars/?utm_source=campaign'));
        $set = '/help/avatars/' . $this->avatars->set('Cats', 1)->id . '/';
        self::assertStringEndsWith($set, $this->canonical($set . '?utm_source=campaign'));
    }

    public function testThePagesOfASignedInUserNameNoAddress(): void
    {
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());
        $set = $this->avatars->set('Cats', 1);
        $avatar = $this->avatars->catalog->getAvatars($set->id)->firstOrFail();

        foreach (['/help/smilies/my/', '/help/avatars/' . $set->id . '/set/' . $avatar->id . '/'] as $uri) {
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
