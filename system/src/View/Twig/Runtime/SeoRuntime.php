<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Runtime;

use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\NavChain;
use Johncms\Seo\AlternateLinks;
use Johncms\Seo\StructuredData;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;

/**
 * What the head of a page tells the services that read it rather than the visitor: the Open
 * Graph tags of a link preview, the translations of the page and the JSON-LD graph of a search
 * engine.
 */
final readonly class SeoRuntime implements RuntimeExtensionInterface
{
    /** The language of the interface → the locale Open Graph names it by. */
    private const array LOCALES = [
        'ar' => 'ar_AR',
        'az' => 'az_AZ',
        'bn' => 'bn_IN',
        'de' => 'de_DE',
        'en' => 'en_US',
        'es' => 'es_LA',
        'et' => 'et_EE',
        'fa' => 'fa_IR',
        'fr' => 'fr_FR',
        'hi' => 'hi_IN',
        'id' => 'id_ID',
        'it' => 'it_IT',
        'ka' => 'ka_GE',
        'kk' => 'kk_KZ',
        'ky' => 'ky_KG',
        'lt' => 'lt_LT',
        'pl' => 'pl_PL',
        'pt' => 'pt_BR',
        'ro' => 'ro_RO',
        'ru' => 'ru_RU',
        'sr' => 'sr_RS',
        'th' => 'th_TH',
        'tk' => 'tk_TM',
        'tr' => 'tr_TR',
        'uk' => 'uk_UA',
        'ur' => 'ur_PK',
        'uz' => 'uz_UZ',
        'vi' => 'vi_VN',
        'zh-Hans' => 'zh_CN',
        'zh-Hant' => 'zh_TW',
    ];

    /**
     * A script element ends at the first `</script>` whatever the JSON around it says, so the
     * text a user wrote is kept from closing it; the rest keeps the graph readable.
     */
    private const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
        | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;

    public function __construct(
        private StructuredData $structuredData,
        private SiteBaseUrl $siteBaseUrl,
        private RequestStack $requestStack,
        private NavChain $navChain,
        private AlternateLinks $alternateLinks,
    ) {
    }

    /** An address of the site as an absolute URL: what a preview or a search engine needs. */
    public function absoluteUrl(string $url): string
    {
        if ($url === '' || preg_match('~^https?://~i', $url) === 1) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            return 'https:' . $url;
        }

        $request = $this->requestStack->getCurrentRequest();

        return $this->siteBaseUrl->resolve($request instanceof Request ? $request : null) . '/' . ltrim($url, '/');
    }

    /** The Open Graph locale of a language of the interface; empty for one it has no name for. */
    public function openGraphLocale(string $language): string
    {
        return self::LOCALES[$language] ?? '';
    }

    /**
     * The translations of the page, by language, x-default included; empty for a page that has
     * none (see AlternateLinks).
     *
     * @return array<string, string>
     */
    public function alternateLinks(): array
    {
        return $this->alternateLinks->all();
    }

    /**
     * Where the language menu leads on a page with translations: the translation into this
     * language, or, for a language the page is not translated into, the page for everybody else
     * (x-default) switched to it with ?setlng — the language of a translated address would
     * override the choice. Null on a page without translations, or without x-default among them,
     * where the menu switches the language of the address the visitor is on.
     *
     * An address of this site comes as a path: the visitor stays on the host, the port and the
     * scheme they opened the site at, whatever address the settings give it.
     */
    public function languageUrl(string $language): ?string
    {
        $translation = $this->alternateLinks->urlOf($language);
        if ($translation !== null) {
            return $this->pathOnThisSite($translation);
        }

        $default = $this->alternateLinks->all()[AlternateLinks::DEFAULT] ?? null;
        if ($default === null) {
            return null;
        }

        return $this->pathOnThisSite($default) . (str_contains($default, '?') ? '&' : '?') . http_build_query(['setlng' => $language]);
    }

    /** An absolute address of this site as its path; one of another site stays as it is. */
    private function pathOnThisSite(string $url): string
    {
        $request = $this->requestStack->getCurrentRequest();
        $base = $this->siteBaseUrl->resolve($request instanceof Request ? $request : null);

        return $base !== '' && str_starts_with($url, $base . '/') ? substr($url, strlen($base)) : $url;
    }

    /**
     * The graph of the page: what its controller described, and the breadcrumbs of a page with a
     * canonical address. Nothing when there is neither.
     */
    public function structuredData(string $canonical = ''): Markup
    {
        $nodes = $this->structuredData->all();
        $breadcrumbs = $canonical !== '' ? $this->breadcrumbs($canonical) : null;
        if ($breadcrumbs !== null) {
            $nodes[] = $breadcrumbs;
        }

        if ($nodes === []) {
            return new Markup('', 'UTF-8');
        }

        $json = json_encode(['@context' => 'https://schema.org', '@graph' => $nodes], self::JSON_FLAGS);

        return new Markup($json === false ? '' : '<script type="application/ld+json">' . $json . '</script>', 'UTF-8');
    }

    /**
     * The navigation chain as a BreadcrumbList. JSON-LD rather than attributes in the markup of
     * the chain: Yandex builds the breadcrumbs of a snippet from JSON-LD only, Google reads both.
     *
     * A step without an address is left out, since a search engine cannot link it; the page itself
     * closes the chain with its canonical address. A chain of the page alone says nothing.
     *
     * @return array<string, mixed>|null
     */
    private function breadcrumbs(string $canonical): ?array
    {
        $chain = $this->navChain->getAll();
        $last = array_key_last($chain);
        $elements = [];
        foreach ($chain as $key => $step) {
            $name = trim((string) ($step['name'] ?? ''));
            $url = $key === $last ? $canonical : (string) ($step['url'] ?? '');
            if ($name === '' || $url === '') {
                continue;
            }

            $elements[] = [
                '@type'    => 'ListItem',
                'position' => count($elements) + 1,
                'name'     => $name,
                'item'     => $this->absoluteUrl($url),
            ];
        }

        return count($elements) > 1 ? ['@type' => 'BreadcrumbList', 'itemListElement' => $elements] : null;
    }
}
