<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Services;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\External\ExternalIdentityProviderRegistry;
use Johncms\Modules\Admin\Application\DTO\AccountSessionDTO;
use Johncms\Users\User;
use Johncms\Utils\UserAgentParser;

/**
 * The rows of the sessions tab.
 *
 * Where a device is — its address and the full User-Agent — is shown only to whoever may see where
 * accounts come from. Everybody else gets the browser and the system, which is enough to tell two
 * devices apart and says next to nothing about the person.
 */
final readonly class AccountSessionMapper
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private ExternalIdentityProviderRegistry $providers,
    ) {
    }

    /**
     * @param list<AccountSessionDTO> $sessions
     *
     * @return list<array<string, mixed>>
     */
    public function map(User $user, array $sessions): array
    {
        $mayReadOrigin = $this->accessChecker->allows(CorePermissions::USERS_ORIGIN_VIEW);

        return array_map(
            fn (AccountSessionDTO $session): array => [
                'device'       => UserAgentParser::summarize($session->userAgent),
                'user_agent'   => $mayReadOrigin ? $session->userAgent : '',
                'ip'           => $mayReadOrigin ? $session->ip : '',
                'ip_url'       => $mayReadOrigin && $session->ip !== '' ? '/admin/ip-search?ip=' . rawurlencode($session->ip) : '',
                'method'       => $this->method($session),
                'created_at'   => $session->createdAt,
                'last_used_at' => $session->lastUsedAt,
                'expires_at'   => $session->expiresAt,
                'remember'     => $session->remember,
                'current'      => $session->isCurrent,
                'impersonator' => $this->impersonator($session),
                // The session the page is viewed from is left by signing out.
                'revoke_url'   => $session->isCurrent ? '' : '/admin/users/' . $user->id . '/sessions/' . $session->id . '/revoke',
            ],
            $sessions
        );
    }

    /**
     * How the session was opened, as the visitor saw it.
     */
    private function method(AccountSessionDTO $session): string
    {
        if ($session->impersonatorId !== null) {
            return __('Browsing as the user');
        }

        if ($session->authProvider === null) {
            return __('Password');
        }

        // A service whose module is gone keeps its key.
        return $this->providers->get($session->authProvider)?->label() ?? $session->authProvider;
    }

    /**
     * @return array{name: string, url: string|null}|null
     */
    private function impersonator(AccountSessionDTO $session): ?array
    {
        if ($session->impersonatorId === null) {
            return null;
        }

        return $session->impersonatorName === null
            ? ['name' => '#' . $session->impersonatorId, 'url' => null]
            : ['name' => $session->impersonatorName, 'url' => '/admin/users/' . $session->impersonatorId];
    }
}
