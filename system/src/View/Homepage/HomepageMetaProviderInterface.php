<?php

declare(strict_types=1);

namespace Johncms\View\Homepage;

/**
 * How a module that takes over the home page — a landing in place of the greeting — names it in
 * search results and link previews, instead of the title and the description of the settings.
 *
 * A module implements this and the container tags it. When several modules answer, the first one
 * in the order of the modules wins: the home page has one title.
 */
interface HomepageMetaProviderInterface
{
    /** Null when the module leaves the home page to the settings. */
    public function homepageMeta(): ?HomepageMeta;
}
