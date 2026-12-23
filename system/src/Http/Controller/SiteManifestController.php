<?php

declare(strict_types=1);

namespace Johncms\Http\Controller;

use Johncms\Http\CacheableJsonResponse;
use Johncms\View\SiteIcon\SiteManifest;

final readonly class SiteManifestController
{
    public const string URL = '/site.webmanifest';

    private const int MAX_AGE = 3600;

    public function __construct(private SiteManifest $manifest)
    {
    }

    public function __invoke(): CacheableJsonResponse
    {
        $response = new CacheableJsonResponse($this->manifest->build(), headers: ['Content-Type' => 'application/manifest+json']);
        $response->setPrivate();
        $response->setMaxAge(self::MAX_AGE);

        return $response;
    }
}
