<?php

declare(strict_types=1);

namespace Johncms\View\Homepage;

/**
 * The title and the description of the home page: the first a switched-on module gives
 * (HomepageMetaProviderInterface), field by field, then the ones of the settings.
 */
final readonly class HomepageMetaResolver
{
    /**
     * @param iterable<HomepageMetaProviderInterface> $providers
     */
    public function __construct(private iterable $providers)
    {
    }

    public function resolve(string $title, string $description): HomepageMeta
    {
        foreach ($this->providers as $provider) {
            $meta = $provider->homepageMeta();
            if ($meta !== null) {
                return new HomepageMeta(
                    title:       $meta->title ?? $title,
                    description: $meta->description ?? $description,
                );
            }
        }

        return new HomepageMeta(title: $title, description: $description);
    }
}
