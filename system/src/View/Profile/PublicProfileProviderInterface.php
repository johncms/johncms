<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

/**
 * Something of the module in the card of a member that guests and search engines open.
 *
 * Only what a guest may read anyway belongs here. A card no module has anything for is served
 * but kept out of the search index.
 */
interface PublicProfileProviderInterface
{
    /** Null when the member has nothing here a guest may read. */
    public function publicProfile(int $userId): ?PublicProfileBlock;

    /**
     * The members publicProfile() has something for: their cards go to the sitemap.
     *
     * @return iterable<int>
     */
    public function publicAuthorIds(): iterable;
}
