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
     * @param array<string, mixed> $queryParams
     */
    public function buildPaginated(Request $request, string $path, int $page, array $queryParams = []): string
    {
        unset($queryParams['page']);
        if ($page > 1) {
            $queryParams['page'] = $page;
        }

        return $this->build($request, $path, $queryParams);
    }
}
