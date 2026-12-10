<?php

declare(strict_types=1);

namespace Johncms\Http;

/** Builds absolute canonical URLs from an explicit path and query parameter set. */
final readonly class CanonicalUrlBuilder
{
    public function __construct(
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    public function build(Request $request, string $path, array $queryParams = []): string
    {
        return $this->siteBaseUrl->resolve($request) . $this->queryStringBuilder->build(
            path:        $path,
            queryParams: [],
            addParams:   $queryParams,
        );
    }

    /**
     * An address that may be a path of the site or a URL already, such as the address of a file
     * a storage hands out, as an absolute URL. Empty stays empty: there is nothing to point to.
     */
    public function absolute(Request $request, string $url): string
    {
        if ($url === '' || preg_match('~^https?://~i', $url) === 1) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            return 'https:' . $url;
        }

        return $this->siteBaseUrl->resolve($request) . '/' . ltrim($url, '/');
    }

    /**
     * The first page leaves the page parameter out; any later page puts it after the filters.
     *
     * @param array<string, mixed> $queryParams
     */
    public function buildPaginated(
        Request $request,
        string $path,
        int $page,
        array $queryParams = [],
        string $pageParam = 'page',
    ): string {
        unset($queryParams[$pageParam]);
        if ($page > 1) {
            $queryParams[$pageParam] = $page;
        }

        return $this->build($request, $path, $queryParams);
    }
}
