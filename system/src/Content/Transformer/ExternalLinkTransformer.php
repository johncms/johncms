<?php

declare(strict_types=1);

namespace Johncms\Content\Transformer;

use Dom\Element;
use Dom\HTMLDocument;
use Johncms\Content\ContentContext;
use Johncms\Content\Link\RedirectLink;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Marks the links that leave the site, so that a search engine does not take what a visitor
 * linked for a recommendation of the site, and spam in the posts gains nothing.
 *
 * A text of the editors keeps its links as they are. In every text a link through the old
 * /redirect/ page becomes a direct one.
 */
final readonly class ExternalLinkTransformer implements ContentTransformerInterface
{
    /** "ugc" says who wrote the link; the search engines that do not know it go by "nofollow". */
    private const array RELATIONS = ['ugc', 'nofollow', 'noopener'];

    public function __construct(
        private SiteBaseUrl $siteBaseUrl,
        private RequestStack $requestStack,
    ) {
    }

    public function priority(): int
    {
        // After the images got their links: a picture of another site is a link out as well.
        return 20;
    }

    public function transform(HTMLDocument $document, ContentContext $context): void
    {
        $ownHosts = null;
        foreach ($document->querySelectorAll('a[href]') as $link) {
            if (! $link instanceof Element) {
                continue;
            }

            $href = $link->getAttribute('href') ?? '';
            $target = RedirectLink::target($href);
            if ($target !== null) {
                $link->setAttribute('href', $target);
                $href = $target;
            }

            if ($context->editorial || preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//~i', $href) !== 1) {
                continue;
            }

            $ownHosts ??= $this->ownHosts();
            if (in_array($this->host($href), $ownHosts, true)) {
                continue;
            }

            $relations = preg_split('/\s+/', $link->getAttribute('rel') ?? '', flags: PREG_SPLIT_NO_EMPTY) ?: [];
            $link->setAttribute('rel', implode(' ', array_unique([...self::RELATIONS, ...$relations])));
        }
    }

    /**
     * The host of the settings and the one the page is opened at.
     *
     * @return list<string>
     */
    private function ownHosts(): array
    {
        $request = $this->requestStack->getCurrentRequest();

        return array_values(array_filter([
            $this->host($this->siteBaseUrl->resolve()),
            $request instanceof Request ? $this->host($request->getSchemeAndHttpHost()) : '',
        ]));
    }

    /** Without "www.", which names the same site. Empty for an address that cannot be read. */
    private function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? (string) preg_replace('/^www\./', '', strtolower($host)) : '';
    }
}
