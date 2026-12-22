<?php

declare(strict_types=1);

namespace Tests\Functional\Content;

use Dom\Element;
use Dom\HTMLDocument;
use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Functional\FunctionalTestCase;

/**
 * The links out of the site, through the whole pipeline: the sanitizer has its say about them too.
 */
final class ExternalLinksTest extends FunctionalTestCase
{
    public function testALinkOfAVisitorIsNoRecommendationOfTheSite(): void
    {
        self::assertSame('ugc nofollow noopener', $this->link('<a href="https://example.org/">x</a>')->getAttribute('rel'));
        self::assertSame('ugc nofollow noopener', $this->link('See https://example.org/page')->getAttribute('rel'), 'A bare address became a link.');

        $blank = explode(' ', (string) $this->link('<a href="https://example.org/" target="_blank">x</a>')->getAttribute('rel'));
        self::assertContains('noreferrer', $blank, 'What the sanitizer asked for stays.');
        self::assertSame(array_unique($blank), $blank);
    }

    #[DataProvider('ownLinks')]
    public function testALinkWithinTheSiteIsLeftAlone(string $href): void
    {
        self::assertNull($this->link('<a href="' . $href . '">x</a>')->getAttribute('rel'));
    }

    /** @return iterable<string, array{string}> */
    public static function ownLinks(): iterable
    {
        yield 'a path' => ['/forum/'];
        yield 'the address of the settings' => ['https://site.test/forum/'];
        yield 'the same with www' => ['http://www.site.test/forum/'];
        yield 'mail' => ['mailto:user@example.org'];
    }

    public function testAnotherSiteWithASimilarNameIsExternal(): void
    {
        self::assertNotNull($this->link('<a href="https://site.test.example.org/">x</a>')->getAttribute('rel'));
    }

    public function testATextOfTheEditorsKeepsItsLinks(): void
    {
        $link = $this->link('<a href="https://site.test/redirect/?url=https%3A%2F%2Fexample.org%2F">x</a>', new ContentContext(editorial: true));

        self::assertNull($link->getAttribute('rel'));
        self::assertSame('https://example.org/', $link->getAttribute('href'));
    }

    #[DataProvider('wrappedLinks')]
    public function testALinkThroughTheRedirectPageBecomesDirect(string $wrapped, string $direct): void
    {
        self::assertSame($direct, $this->link('<a href="' . $wrapped . '">x</a>')->getAttribute('href'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrappedLinks(): iterable
    {
        yield 'the query of the address' => ['https://old.test/redirect/?url=http%3A%2F%2Fexample.org%2F%3Fa%3D1%26b%3D2', 'http://example.org/?a=1&b=2'];
        yield 'an encoded address' => ['/redirect/?url=http%3A%2F%2Fexample.org%2F%3Fq%3D%25D0%25BE', 'http://example.org/?q=%D0%BE'];
        yield 'escaped before it was encoded' => ['/redirect/?url=http%3A%2F%2Fexample.org%2F%3Fa%3D1%26amp%3Bb%3D2', 'http://example.org/?a=1&b=2'];
        yield 'a script' => ['/redirect/?url=javascript%3A%2F%2Fexample.org%2F%250Aalert(1)', '/redirect/?url=javascript%3A%2F%2Fexample.org%2F%250Aalert(1)'];
    }

    public function testAWrappedLinkToTheSiteItselfIsNotExternal(): void
    {
        self::assertNull($this->link('<a href="/redirect/?url=https%3A%2F%2Fsite.test%2Fforum%2F">x</a>')->getAttribute('rel'));
    }

    public function testAPageTellsOtherSitesOnlyTheNameOfTheSite(): void
    {
        self::assertSame('strict-origin-when-cross-origin', $this->handleRequest('/guestbook/')->headers->get('Referrer-Policy'));
        self::assertSame('strict-origin-when-cross-origin', $this->handleRequest('/no-such-page/')->headers->get('Referrer-Policy'));
    }

    private function link(string $html, ContentContext $context = new ContentContext()): Element
    {
        $renderer = $this->container()->get(ContentRendererInterface::class);
        self::assertInstanceOf(ContentRendererInterface::class, $renderer);
        $rendered = $this->withConfig(
            ['johncms' => ['homeurl' => 'https://site.test']],
            static fn (): string => (string) $renderer->render($html, $context),
        );
        $link = HTMLDocument::createFromString($rendered, LIBXML_NOERROR)->querySelector('a');
        self::assertInstanceOf(Element::class, $link, $rendered);

        return $link;
    }
}
