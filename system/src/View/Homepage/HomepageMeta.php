<?php

declare(strict_types=1);

namespace Johncms\View\Homepage;

/**
 * The title and the description a module gives the home page in place of the ones of the
 * settings: those are a single text, and a module whose sections are translated names the page
 * in the language it is shown in.
 */
final readonly class HomepageMeta
{
    /**
     * @param string|null $title       The title of the page, without the name of the site; null keeps the one of the settings.
     * @param string|null $description Its meta description; null keeps the one of the settings.
     */
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
    ) {
    }
}
