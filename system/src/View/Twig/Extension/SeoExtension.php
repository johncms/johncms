<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Extension;

use Johncms\View\Twig\Runtime\SeoRuntime;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** The tags of the head that services read: Open Graph, the translations of the page and JSON-LD. */
final class SeoExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('absolute_url', [SeoRuntime::class, 'absoluteUrl']),
            new TwigFunction('og_locale', [SeoRuntime::class, 'openGraphLocale']),
            new TwigFunction('alternate_links', [SeoRuntime::class, 'alternateLinks']),
            new TwigFunction('language_url', [SeoRuntime::class, 'languageUrl']),
            new TwigFunction('language_switch_url', [SeoRuntime::class, 'languageSwitchUrl']),
            new TwigFunction('structured_data', [SeoRuntime::class, 'structuredData']),
        ];
    }
}
