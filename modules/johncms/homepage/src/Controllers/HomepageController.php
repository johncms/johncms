<?php

declare(strict_types=1);

namespace Johncms\Modules\Homepage\Controllers;

use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Seo\StructuredData;
use Johncms\View\Homepage\HomepageBlocks;
use Johncms\View\Homepage\HomepageBlock;
use Johncms\View\Homepage\HomepageBlockPosition;
use Johncms\View\Homepage\HomepageMetaResolver;

final readonly class HomepageController
{
    public function __construct(
        private NavChain $navChain,
        private HomepageBlocks $blocks,
        private CanonicalUrlBuilder $canonicalUrls,
        private StructuredData $structuredData,
        private HomepageMetaResolver $meta,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        // Marks the request, not the process: Ads and Counters read the flag from here to pick
        // what belongs on the home page. It used to be the _IS_HOMEPAGE constant, which cannot be
        // unset — under a long-running runtime every page served after the home page inherited it.
        $request->attributes->set('is_homepage', true);
        $this->navChain->showHomePage(false);

        $config = config('johncms');
        $blocks = $this->blocks->all();
        $meta = $this->meta->resolve(
            title:       (string) ($config['meta_title'] ?? ''),
            description: (string) ($config['meta_desc'] ?? ''),
        );
        $home = $this->canonicalUrls->build($request, '/');
        $this->describeSite($request, $home, (string) $config['copyright'], (string) ($config['site_logo_url'] ?? ''));

        return new ViewResponse(
            '@homepage/public/index.twig',
            [
                'canonical'     => $this->canonicalUrls->build($request, $this->pagePath($request)),
                'title'         => $meta->title,
                'keywords'      => $config['meta_key'],
                'description'   => $meta->description,
                'hero_blocks'   => $this->at($blocks, HomepageBlockPosition::Hero),
                'blocks'        => $this->at($blocks, HomepageBlockPosition::Content),
                'bottom_blocks' => $this->at($blocks, HomepageBlockPosition::Bottom),
                'site_name'     => $config['copyright'],
                'welcome_text'  => trim($config['homepage_welcome'] ?? ''),
            ]
        );
    }

    /**
     * The address the page is served at, with its slash: `/`, or `/uk/` for a module that serves
     * the home page in a language of its own (Route::LOCALE_PARAMETER). The site itself stays at
     * `/` in the graph, whichever of them describes it.
     */
    private function pagePath(Request $request): string
    {
        $path = trim($request->getPathInfo(), '/');

        return $path === '' ? '/' : '/' . $path . '/';
    }

    /**
     * @param list<HomepageBlock> $blocks
     * @return list<HomepageBlock>
     */
    private function at(array $blocks, HomepageBlockPosition $position): array
    {
        return array_values(array_filter($blocks, static fn (HomepageBlock $block): bool => $block->position === $position));
    }

    /**
     * The site and whoever runs it, for the knowledge panel of a search engine. The logo is the one
     * set in the settings, if any: the icon of the theme is not a logo of the site.
     */
    private function describeSite(Request $request, string $home, string $name, string $logo): void
    {
        $organization = ['@type' => 'Organization', '@id' => $home . '#organization', 'name' => $name, 'url' => $home];
        if ($logo !== '') {
            $organization['logo'] = $this->canonicalUrls->absolute($request, $logo);
        }

        $this->structuredData->add($organization);
        $this->structuredData->add([
            '@type'     => 'WebSite',
            '@id'       => $home . '#website',
            'name'      => $name,
            'url'       => $home,
            'publisher' => ['@id' => $home . '#organization'],
        ]);
    }
}
