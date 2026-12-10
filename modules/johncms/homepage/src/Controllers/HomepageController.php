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

final readonly class HomepageController
{
    public function __construct(
        private NavChain $navChain,
        private HomepageBlocks $blocks,
        private CanonicalUrlBuilder $canonicalUrls,
        private StructuredData $structuredData,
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
        $home = $this->canonicalUrls->build($request, '/');
        $this->describeSite($request, $home, (string) $config['copyright'], (string) ($config['site_logo_url'] ?? ''));

        return new ViewResponse(
            '@homepage/public/index.twig',
            [
                'canonical'   => $home,
                'title'       => $config['meta_title'] ?? '',
                'keywords'    => $config['meta_key'],
                'description' => $config['meta_desc'],
                'blocks'      => array_values(array_filter($blocks, static fn (HomepageBlock $block): bool => $block->position === HomepageBlockPosition::Content)),
                'bottom_blocks' => array_values(array_filter($blocks, static fn (HomepageBlock $block): bool => $block->position === HomepageBlockPosition::Bottom)),
                'site_name'   => $config['copyright'],
                'welcome_text' => trim($config['homepage_welcome'] ?? ''),
            ]
        );
    }

    /**
     * The site and whoever runs it, for the knowledge panel of a search engine. The logo is the one
     * set in the settings, if any: the icon of the theme is not a logo of the site.
     */
    private function describeSite(Request $request, string $home, string $name, string $logo): void
    {
        $organization = ['@type' => 'Organization', '@id' => $home . '#organization', 'name' => $name, 'url' => $home];
        if ($logo !== '') {
            $organization['logo'] = preg_match('~^https?://~i', $logo) === 1 ? $logo : $this->canonicalUrls->build($request, $logo);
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
