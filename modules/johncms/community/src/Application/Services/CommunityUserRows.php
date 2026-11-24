<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Services;

use Johncms\Auth\Authorization\UserOriginVisibility;
use Johncms\Users\User;

final readonly class CommunityUserRows
{
    public function __construct(private UserOriginVisibility $originVisibility)
    {
    }

    /**
     * @param list<User> $users
     * @return list<array<string, mixed>>
     */
    public function map(array $users): array
    {
        $visible = $this->originVisibility->visibleAccounts(array_map(static fn (User $user): int => $user->id, $users));

        return array_map(
            static fn (User $user): array => [
                'id'          => $user->id,
                'name'        => $user->name,
                'is_online'   => $user->is_online,
                'rights_name' => $user->rights_name,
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
