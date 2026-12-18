<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Auth\Session\AuthSession;
use Johncms\Auth\Session\AuthSessionManager;
use Johncms\Modules\Admin\Application\DTO\AccountSessionDTO;
use Johncms\Modules\Admin\Domain\Repository\UserEditRepositoryInterface;
use Johncms\Users\User;

/**
 * The devices an account is signed in on, for the staff.
 *
 * An administrator browsing as the user is listed only to somebody who may do the same: to anybody
 * else the visit stays as invisible as it is to the user.
 */
final readonly class GetAccountSessionsUseCase
{
    public function __construct(
        private AuthSessionManager $sessions,
        private UserEditRepositoryInterface $users,
        private AccessCheckerInterface $accessChecker,
        private CurrentUser $currentUser,
    ) {
    }

    /**
     * @return list<AccountSessionDTO> The latest activity first.
     */
    public function execute(User $user, ?int $now = null): array
    {
        $currentSessionId = $this->currentUser->identity()->sessionId;
        $sessions = $this->sessions->allActiveFor($user->id, $now);

        if (! $this->accessChecker->allows(CorePermissions::USERS_IMPERSONATE)) {
            $sessions = $sessions->reject(static fn (AuthSession $session): bool => $session->is_impersonation);
        }

        $names = [];

        return array_values(
            $sessions->map(
                function (AuthSession $session) use ($currentSessionId, &$names): AccountSessionDTO {
                    $impersonatorId = $session->impersonator_id;

                    if ($impersonatorId !== null && ! array_key_exists($impersonatorId, $names)) {
                        $names[$impersonatorId] = $this->users->findById($impersonatorId)?->name;
                    }

                    return new AccountSessionDTO(
                        id: $session->id,
                        ip: $session->ip,
                        userAgent: $session->user_agent,
                        authProvider: $session->auth_provider,
                        createdAt: $session->created_at,
                        lastUsedAt: $session->last_used_at,
                        expiresAt: $session->expires_at,
                        remember: $session->remember,
                        isCurrent: $session->id === $currentSessionId,
                        impersonatorId: $impersonatorId,
                        impersonatorName: $impersonatorId === null ? null : $names[$impersonatorId],
                    );
                }
            )->all()
        );
    }
}
