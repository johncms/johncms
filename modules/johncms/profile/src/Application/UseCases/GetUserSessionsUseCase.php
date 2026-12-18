<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Auth\External\ExternalIdentityProviderRegistry;
use Johncms\Auth\Session\AuthSession;
use Johncms\Auth\Session\AuthSessionManager;
use Johncms\Modules\Profile\Application\DTO\UserSessionDTO;
use Johncms\Modules\Profile\Application\Services\DeviceAppearance;
use Johncms\Utils\UserAgentParser;

/**
 * The devices the visitor is signed in on.
 *
 * Only their own: nobody is shown somebody else's sessions, and an administrator browsing as
 * this user is not shown at all — AuthSessionManager leaves impersonation sessions out of the
 * list, so the visit stays invisible to the account it was made under.
 */
final readonly class GetUserSessionsUseCase
{
    public function __construct(
        private AuthSessionManager $sessions,
        private CurrentUser $currentUser,
        private ExternalIdentityProviderRegistry $providers,
        private DeviceAppearance $appearance,
    ) {
    }

    /**
     * @return list<UserSessionDTO>
     */
    public function execute(): array
    {
        $identity = $this->currentUser->identity();

        return $this->sessions->activeFor($identity->userId)
            ->map(
                fn (AuthSession $session): UserSessionDTO => $this->session($session, $identity->sessionId)
            )
            ->values()
            ->all();
    }

    private function session(AuthSession $session, ?int $currentSessionId): UserSessionDTO
    {
        $appearance = $this->appearance->of($session->user_agent);

        return new UserSessionDTO(
            id: $session->id,
            ip: $session->ip,
            userAgent: $session->user_agent,
            lastUsedAt: $session->last_used_at,
            createdAt: $session->created_at,
            expiresAt: $session->expires_at,
            remember: $session->remember,
            isCurrent: $session->id === $currentSessionId,
            signedInWith: $this->signedInWith($session),
            viaService: $session->auth_provider !== null,
            device: UserAgentParser::summarize($session->user_agent),
            deviceIcon: $appearance['icon'],
            deviceTone: $appearance['tone'],
        );
    }

    /**
     * How the session was opened, as a phrase that reads on its own: the list shows it without a
     * label beside it.
     */
    private function signedInWith(AuthSession $session): string
    {
        if ($session->auth_provider === null) {
            return __('Signed in with a password');
        }

        // A service whose module is gone keeps its key.
        return sprintf(
            __('Signed in through %s'),
            $this->providers->get($session->auth_provider)?->label() ?? $session->auth_provider
        );
    }
}
