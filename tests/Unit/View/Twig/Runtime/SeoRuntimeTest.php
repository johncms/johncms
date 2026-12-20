<?php

declare(strict_types=1);

namespace Tests\Unit\View\Twig\Runtime;

use Johncms\Config\ConfigRepository;
use Johncms\Http\SiteBaseUrl;
use Johncms\NavChain;
use Johncms\Seo\AlternateLinks;
use Johncms\Seo\StructuredData;
use Johncms\View\Twig\Runtime\SeoRuntime;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The head tags that services read: absolute addresses, the locale of Open Graph, the translations
 * of the page and a JSON-LD graph that the text of a user cannot break out of.
 */
final class SeoRuntimeTest extends TestCase
{
    private StructuredData $structuredData;
    private NavChain $navChain;
    private AlternateLinks $alternateLinks;
    private SeoRuntime $runtime;

    protected function setUp(): void
    {
        ConfigRepository::init(['johncms' => ['homeurl' => 'https://example.test/']]);
        $this->structuredData = new StructuredData();
        $this->navChain = new NavChain();
        $this->navChain->showHomePage(false);
        $this->alternateLinks = new AlternateLinks();
        $this->runtime = new SeoRuntime($this->structuredData, new SiteBaseUrl(), new RequestStack(), $this->navChain, $this->alternateLinks);
    }

    protected function tearDown(): void
    {
        ConfigRepository::init([]);
    }

    public function testAnAddressOfTheSiteBecomesAbsolute(): void
    {
        self::assertSame('https://example.test/upload/logo.png', $this->runtime->absoluteUrl('/upload/logo.png'));
        self::assertSame('https://example.test/upload/logo.png', $this->runtime->absoluteUrl('upload/logo.png'));
        self::assertSame('https://cdn.example.test/a.png', $this->runtime->absoluteUrl('https://cdn.example.test/a.png'));
        self::assertSame('https://cdn.example.test/a.png', $this->runtime->absoluteUrl('//cdn.example.test/a.png'));
        self::assertSame('', $this->runtime->absoluteUrl(''));
    }

    public function testTheLocaleIsNamedTheWayOpenGraphDoes(): void
    {
        self::assertSame('ru_RU', $this->runtime->openGraphLocale('ru'));
        self::assertSame('', $this->runtime->openGraphLocale('xx'));
    }

    public function testAPageListsItsTranslations(): void
    {
        $this->alternateLinks->add('en', 'https://example.test/en/');
        $this->alternateLinks->add('uk', 'https://example.test/uk/');
        $this->alternateLinks->add(AlternateLinks::DEFAULT, 'https://example.test/');

        self::assertSame(
            [
                'en'        => 'https://example.test/en/',
                'uk'        => 'https://example.test/uk/',
                'x-default' => 'https://example.test/',
            ],
            $this->runtime->alternateLinks(),
        );
    }

    public function testTheMenuLeadsToATranslationOrSwitchesThePageForEverybodyElse(): void
    {
        $this->alternateLinks->add('uk', 'https://example.test/uk/');
        $this->alternateLinks->add(AlternateLinks::DEFAULT, 'https://example.test/');

        // Paths: the visitor stays on the host and the port they opened the site at.
        self::assertSame('/uk/', $this->runtime->languageUrl('uk'));
        self::assertNull($this->runtime->languageUrl('ru'), 'A language the page is not translated into.');
        self::assertSame('/', $this->runtime->languageSwitchUrl());
    }

    public function testThePageForEverybodyElseKeepsItsQuery(): void
    {
        $this->alternateLinks->add(AlternateLinks::DEFAULT, 'https://example.test/search/?q=cms');

        self::assertSame('/search/?q=cms', $this->runtime->languageSwitchUrl());
    }

    public function testATranslationOnAnotherSiteKeepsItsAddress(): void
    {
        $this->alternateLinks->add('uk', 'https://uk.example.test/');
        $this->alternateLinks->add(AlternateLinks::DEFAULT, 'https://example.test.evil/');

        self::assertSame('https://uk.example.test/', $this->runtime->languageUrl('uk'));
        self::assertSame('https://example.test.evil/', $this->runtime->languageSwitchUrl());
    }

    public function testWithoutTranslationsOrThePageForEverybodyElseTheMenuSwitchesThisPage(): void
    {
        self::assertSame([], $this->runtime->alternateLinks());
        self::assertNull($this->runtime->languageUrl('en'));

        $this->alternateLinks->add('uk', 'https://example.test/uk/');
        self::assertNull($this->runtime->languageUrl('en'));
        self::assertSame('', $this->runtime->languageSwitchUrl());
    }

    public function testTheTranslationsOfARequestDoNotOutliveIt(): void
    {
        $this->alternateLinks->add('en', 'https://example.test/en/');
        $this->alternateLinks->reset();

        self::assertSame([], $this->alternateLinks->all());
    }

    public function testAPageNobodyDescribedHasNoGraph(): void
    {
        self::assertSame('', (string) $this->runtime->structuredData());
    }

    public function testTheTextOfAUserCannotCloseTheScript(): void
    {
        $this->structuredData->add(['@type' => 'Thing', 'name' => 'A </script><script>alert(1)</script> & more']);

        $html = (string) $this->runtime->structuredData();

        self::assertStringStartsWith('<script type="application/ld+json">', $html);
        self::assertSame(1, substr_count($html, '</script>'));
        $json = substr($html, strlen('<script type="application/ld+json">'), -strlen('</script>'));
        self::assertSame(
            ['@context' => 'https://schema.org', '@graph' => [['@type' => 'Thing', 'name' => 'A </script><script>alert(1)</script> & more']]],
            json_decode($json, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function testTheBreadcrumbsAreAListThatEndsWithThePage(): void
    {
        $this->navChain->add('Home', '/');
        $this->navChain->add('Forum', '/forum/');
        $this->navChain->add('A step without an address');
        $this->navChain->add('A topic');

        self::assertSame(
            [
                '@type'           => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://example.test/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Forum', 'item' => 'https://example.test/forum/'],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => 'A topic', 'item' => 'https://example.test/forum/topic/'],
                ],
            ],
            $this->graph('https://example.test/forum/topic/')[0],
        );
    }

    public function testAChainOfThePageAloneOrAPageWithoutACanonicalAddressHasNoBreadcrumbs(): void
    {
        $this->navChain->add('A topic');
        self::assertSame('', (string) $this->runtime->structuredData('https://example.test/topic/'));

        $this->navChain->add('Another', '/another/');
        self::assertSame('', (string) $this->runtime->structuredData());
    }

    public function testTheNodesOfARequestDoNotOutliveIt(): void
    {
        $this->structuredData->add(['@type' => 'Thing']);
        $this->structuredData->reset();

        self::assertSame([], $this->structuredData->all());
    }

    /** @return list<array<string, mixed>> */
    private function graph(string $canonical): array
    {
        $html = (string) $this->runtime->structuredData($canonical);
        $json = substr($html, strlen('<script type="application/ld+json">'), -strlen('</script>'));

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR)['@graph'];
    }
}
