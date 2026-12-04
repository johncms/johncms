<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Services;

use Johncms\Auth\CurrentUser;
use Johncms\NavChain;

/**
 * The link back to a profile in the breadcrumbs: "My Profile" for the owner, the nickname for
 * anybody else. One rule for every page under a profile, so the chain never names it otherwise.
 */
final readonly class ProfileBreadcrumb
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
    ) {
    }

    public function add(int $profileId, string $profileName): void
    {
        $this->navChain->add($this->name($profileId, $profileName), '/profile/' . $profileId);
    }

    public function name(int $profileId, string $profileName): string
    {
        return $profileId === $this->currentUser->id() ? __('My Profile') : $profileName;
    }
}
