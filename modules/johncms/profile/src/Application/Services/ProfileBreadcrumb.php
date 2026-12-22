<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Services;

use Johncms\Auth\CurrentUser;
use Johncms\NavChain;
use Johncms\View\Profile\MemberListProviderInterface;

/**
 * The way to a profile in the breadcrumbs: "My Profile" for the owner, the list of the members and
 * the nickname for anybody else. One rule for every page of a profile, so the chain never names it
 * otherwise.
 */
final readonly class ProfileBreadcrumb
{
    /** @param iterable<MemberListProviderInterface> $memberLists */
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private iterable $memberLists,
    ) {
    }

    /** @param string|null $url The address of the profile, where it is not the one members open. */
    public function add(int $profileId, string $profileName, ?string $url = null): void
    {
        if ($profileId !== $this->currentUser->id()) {
            $this->addMemberList();
        }

        $this->navChain->add($this->name($profileId, $profileName), $url ?? '/profile/' . $profileId);
    }

    /** The list belongs to a module that may be switched off; the first one the visitor may open is taken. */
    private function addMemberList(): void
    {
        foreach ($this->memberLists as $provider) {
            $list = $provider->memberList();
            if ($list !== null) {
                $this->navChain->add($list['name'], $list['url']);

                return;
            }
        }
    }

    public function name(int $profileId, string $profileName): string
    {
        return $profileId === $this->currentUser->id() ? __('My Profile') : $profileName;
    }
}
