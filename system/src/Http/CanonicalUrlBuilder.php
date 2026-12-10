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
