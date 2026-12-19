<?php

declare(strict_types=1);

namespace Tests\Functional\Homepage;

use Dom\HTMLDocument;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Request;
use Johncms\Modules\Homepage\Controllers\HomepageController;
use Johncms\NavChain;
use Johncms\Seo\AlternateLinks;
use Johncms\Seo\StructuredData;
use Johncms\System\i18n\Translator;
use Johncms\View\Homepage\HomepageBlocks;
use Johncms\View\Homepage\HomepageMeta;
use Johncms\View\Homepage\HomepageMetaProviderInterface;
use Johncms\View\Homepage\HomepageMetaResolver;
use Johncms\View\RendererInterface;
use Tests\Functional\FunctionalTestCase;

/**
 * A home page translated by a module: it names itself in the language it is shown in, lists its
 * translations for a search engine, and the language menu leads to them.
 */
final class HomepageTranslationsTest extends FunctionalTestCase
{
    private const array LANGUAGES = [
        'en' => ['name' => 'English', 'version' => 1.0],
        'ru' => ['name' => 'Русский', 'version' => 1.0],
        'uk' => ['name' => 'Українська', 'version' => 1.0],
    ];

    protected function tearDown(): void
    {
        $this->container()->get(AlternateLinks::class)->reset();

        parent::tearDown();
    }

    public function testTheTitleOfAModuleReplacesTheOneOfTheSettings(): void
    {
        $page = $this->page(new HomepageMeta(title: 'A free CMS', description: 'Forum, news and downloads'));

        self::assertSame('A free CMS', $this->property($page, 'og:title'));
        self::assertSame('Forum, news and downloads', (string) $page->querySelector('meta[name="description"]')?->getAttribute('content'));
    }

    public function testWhatTheModuleLeavesOutComesFromTheSettings(): void
    {
        $page = $this->page(new HomepageMeta(title: 'A free CMS'));

        self::assertSame('A free CMS', $this->property($page, 'og:title'));
        self::assertSame('Described in the settings', (string) $page->querySelector('meta[name="description"]')?->getAttribute('content'));
    }

    public function testThePageListsItsTranslations(): void
    {
        $links = $this->container()->get(AlternateLinks::class);
        $links->add('en', 'https://example.test/en/');
        $links->add('ru', 'https://example.test/ru/');
        $links->add(AlternateLinks::DEFAULT, 'https://example.test/');

        $page = $this->page(null);

        $hreflang = [];
        foreach ($page->querySelectorAll('link[rel="alternate"][hreflang]') as $link) {
            $hreflang[$link->getAttribute('hreflang')] = $link->getAttribute('href');
        }

        self::assertSame(
            [
                'en'        => 'https://example.test/en/',
                'ru'        => 'https://example.test/ru/',
                'x-default' => 'https://example.test/',
            ],
            $hreflang,
        );
        // The page itself is English; the preview names the other language only.
        $alternates = [];
        foreach ($page->querySelectorAll('meta[property="og:locale:alternate"]') as $meta) {
            $alternates[] = $meta->getAttribute('content');
        }

        self::assertSame(['ru_RU'], $alternates);
    }

    public function testTheLanguageMenuLeadsToATranslationAndSwitchesTheRest(): void
    {
        $this->container()->get(AlternateLinks::class)->add('ru', 'https://example.test/ru/');

        $page = $this->page(null);

        $russian = $page->querySelector('.site-language-menu a[lang="ru"]');
        self::assertSame('/ru/', $russian?->getAttribute('href'));
        self::assertFalse($russian->hasAttribute('data-site-language'), 'The script would put ?setlng on it.');

        $ukrainian = $page->querySelector('.site-language-menu a[lang="uk"]');
        self::assertSame('?setlng=uk', $ukrainian?->getAttribute('href'));
        self::assertSame('uk', $ukrainian->getAttribute('data-site-language'));
    }

    public function testALanguageWithoutATranslationLeadsToThePageForEverybodyElse(): void
    {
        $links = $this->container()->get(AlternateLinks::class);
        $links->add('ru', 'https://example.test/ru/');
        $links->add(AlternateLinks::DEFAULT, 'https://example.test/');

        $ukrainian = $this->page(null)->querySelector('.site-language-menu a[lang="uk"]');

        // A translated address would override the choice, so the switch happens on the page without one.
        self::assertSame('/?setlng=uk', $ukrainian?->getAttribute('href'));
        self::assertFalse($ukrainian->hasAttribute('data-site-language'), 'The script would put the address of this page back.');
    }

    public function testAPageWithoutTranslationsListsNone(): void
    {
        self::assertNull($this->page(null)->querySelector('link[rel="alternate"][hreflang]'));
    }

    private function page(?HomepageMeta $meta): HTMLDocument
    {
        $provider = new readonly class ($meta) implements HomepageMetaProviderInterface {
            public function __construct(private ?HomepageMeta $meta)
            {
            }

            public function homepageMeta(): ?HomepageMeta
            {
                return $this->meta;
            }
        };

        $settings = [
            'johncms' => [
                'homeurl'    => 'https://example.test',
                'lng'        => 'en',
                'lng_list'   => self::LANGUAGES,
                'meta_title' => 'Named in the settings',
                'meta_desc'  => 'Described in the settings',
            ],
        ];
        $html = $this->withConfig($settings, function () use ($provider): string {
            $container = $this->container();
            // The page is English: the language the preview names it in, the others alternates.
            $container->get(Translator::class)->setLocale('en');
            $controller = new HomepageController(
                navChain:       $container->get(NavChain::class),
                blocks:         new HomepageBlocks([]),
                canonicalUrls:  $container->get(CanonicalUrlBuilder::class),
                structuredData: $container->get(StructuredData::class),
                meta:           new HomepageMetaResolver([$provider]),
            );
            $view = $controller(Request::create('/'));

            return $container->get(RendererInterface::class)->render($view->template, $view->data);
        });

        return HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }

    private function property(HTMLDocument $page, string $property): string
    {
        return (string) $page->querySelector('meta[property="' . $property . '"]')?->getAttribute('content');
    }
}
