<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application;

use Johncms\Http\QueryStringBuilder;

final readonly class HelpCanonicalPath
{
    public function __construct(
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function forPage(string $path, int $page = 1): string
    {
        return $this->queryStringBuilder->build(
            path:        $path,
            queryParams: [],
            addParams:   $page > 1 ? ['page' => $page] : [],
        );
    }
}
