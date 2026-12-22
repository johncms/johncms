<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

/**
 * The list the profiles of the members are found in: the step above a profile in its breadcrumbs.
 */
interface MemberListProviderInterface
{
    /**
     * Null when the visitor may not open the list.
     *
     * @return array{name: string, url: string}|null
     */
    public function memberList(): ?array;
}
