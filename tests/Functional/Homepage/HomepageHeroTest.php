<?php

declare(strict_types=1);

namespace Tests\Functional\Homepage;

use Dom\HTMLDocument;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Request;
use Johncms\Modules\Homepage\Controllers\HomepageController;
use Johncms\NavChain;
use Johncms\Seo\StructuredData;
use Johncms\View\Homepage\HomepageBlock;
use Johncms\View\Homepage\HomepageBlockPosition;
use Johncms\View\Homepage\HomepageBlockProviderInterface;
use Johncms\View\Homepage\HomepageBlocks;
use Johncms\View\Homepage\HomepageMetaResolver;
use Johncms\View\RendererInterface;
use Tests\Functional\FunctionalTestCase;

/**
 * A module may open the home page with sections of its own: they take the place of the greeting,
 * and the page spans the content area edge to edge.
 */
final class HomepageHeroTest extends FunctionalTestCase
{
    public function testWithoutSectionsOfItsOwnThePageGreetsInsideItsMargins(): void
    {
        $page = HTMLDocument::createFromString((string) $this->handleRequest('/', catch: false)->getContent(), LIBXML_NOERROR);

        self::assertNotNull($page->querySelector('.site-home__welcome h1'));
        self::assertNull($page->querySelector('main.site-content--flush'));
        self::assertNull($page->querySelector('.site-home.site-section'));
    }

    public function testSectionsOfAModuleOpenThePageInPlaceOfTheGreeting(): void
    {
        $page = $this->page(
            new HomepageBlock(
                template: '@online/homepage/users.twig',
                data:     ['users' => [], 'user_count' => 0, 'guest_count' => 0],
                position: HomepageBlockPosition::Hero,
            ),
        );

        self::assertNotNull($page->querySelector('main.site-content--flush'));
        self::assertNull($page->querySelector('.site-home__welcome'));
        self::assertSame('home-online', $page->querySelector('main > section')?->id);
        // The rest of the page keeps its margins inside a band of its own, after the sections.
        self::assertNotNull($page->querySelector('#home-online ~ .site-home.site-section'));
        self::assertNull($page->querySelector('.site-home #home-online'));
    }

    private function page(HomepageBlock ...$blocks): HTMLDocument
    {
        $provider = new class ($blocks) implements HomepageBlockProviderInterface {
            /** @param list<HomepageBlock> $blocks */
            public function __construct(private readonly array $blocks)
            {
            }

            public function homepageBlocks(): iterable
            {
                return $this->blocks;
            }
        };

        $container = $this->container();
        $controller = new HomepageController(
            navChain:       $container->get(NavChain::class),
            blocks:         new HomepageBlocks([$provider]),
            canonicalUrls:  $container->get(CanonicalUrlBuilder::class),
            structuredData: $container->get(StructuredData::class),
            meta:           new HomepageMetaResolver([]),
        );
        $view = $controller(Request::create('/'));

        return HTMLDocument::createFromString($container->get(RendererInterface::class)->render($view->template, $view->data), LIBXML_NOERROR);
    }
}
