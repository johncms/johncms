<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Services;

use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\Authorization\UserOriginVisibility;
use Johncms\Users\User;

final readonly class CommunityUserRows
{
    public function __construct(
        private UserOriginVisibility $originVisibility,
        private StaffTitles $staffTitles,
    ) {
    }

    /**
     * @param list<User> $users
     * @return list<array<string, mixed>>
     */
    public function map(array $users): array
    {
        $userIds = array_map(static fn (User $user): int => $user->id, $users);
        $this->staffTitles->preload($userIds);
        $visible = $this->originVisibility->visibleAccounts($userIds);

        return array_map(
            fn (User $user): array => [
                'id'          => $user->id,
                'name'        => $user->name,
                'is_online'   => $user->is_online,
                'rights_name' => $this->staffTitles->titleFor($user->id),
                'status'      => $user->status,
                'postguest'   => $user->postguest,
                'komm'        => $user->komm,
                'postforum'   => $user->postforum,
                'karma_plus'  => $user->karma_plus,
                'karma_minus' => $user->karma_minus,
                'origin'      => isset($visible[$user->id]) ? [
                    'ip'                      => $user->ip,
                    'ip_via_proxy'            => $user->ip_via_proxy,
                    'search_ip_url'           => $user->search_ip_url,
                    'search_ip_via_proxy_url' => $user->search_ip_via_proxy_url,
                    'browser'                 => $user->browser,
                ] : null,
            ],
            $users,
        );
    }
}
