<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Extension;

use Johncms\View\Twig\Runtime\SeoRuntime;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** The tags of the head that services read: Open Graph and JSON-LD. */
final class SeoExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('absolute_url', [SeoRuntime::class, 'absoluteUrl']),
            new TwigFunction('og_locale', [SeoRuntime::class, 'openGraphLocale']),
            new TwigFunction('structured_data', [SeoRuntime::class, 'structuredData']),
        ];
    }
}
