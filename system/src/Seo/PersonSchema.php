<?php

declare(strict_types=1);

namespace Johncms\Seo;

use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Users\ProfileLinksInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The author of a text as a Person of schema.org. The address of the profile is given only when
 * a guest may open it: a search engine comes as one.
 */
final readonly class PersonSchema
{
    public function __construct(
        private ProfileLinksInterface $profileLinks,
        private SiteBaseUrl $siteBaseUrl,
        private RequestStack $requestStack,
    ) {
    }

    /** @return array{'@type': string, name: string, url?: string} */
    public function of(string $name, ?int $userId): array
    {
        $person = ['@type' => 'Person', 'name' => $name];
        $url = $userId === null ? null : $this->profileLinks->publicUrlOf($userId);
        if ($url !== null) {
            $request = $this->requestStack->getCurrentRequest();
            $person['url'] = $this->siteBaseUrl->resolve($request instanceof Request ? $request : null) . $url;
        }

        return $person;
    }
}
