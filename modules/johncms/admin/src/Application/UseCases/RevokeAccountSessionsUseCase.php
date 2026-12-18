<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Auth\Events\AuthEventLoggerInterface;
use Johncms\Auth\Events\AuthEventType;
use Johncms\Auth\Session\AuthSessionManager;
use Johncms\Auth\Session\AuthSessionRepositoryInterface;
use Johncms\Auth\Session\SessionRevocationReason;
use Johncms\Auth\Session\SignInManager;
use Johncms\Users\User;

/**
 * Signs an account out on a device, or on all of them, from the panel.
 *
 * The staff closing a session and its owner closing it from "my devices" are the same event, told
 * apart by the actor the logger fills in. The session the page is viewed from is never closed
 * here: leaving it is what signing out is for.
 */
final readonly class RevokeAccountSessionsUseCase
{
    public function __construct(
        private AuthSessionManager $sessions,
        private AuthSessionRepositoryInterface $repository,
        private SignInManager $signIn,
        private AccessCheckerInterface $accessChecker,
        private CurrentUser $currentUser,
        private AuthEventLoggerInterface $events,
    ) {
    }

    /**
     * @return bool Whether there was such a session of this account to close.
     */
    public function one(User $user, int $sessionId, ?int $now = null): bool
    {
        $now ??= time();
        $session = $this->repository->findById($sessionId);

        if (
            $session === null
            || $session->user_id !== $user->id
            || ! $session->isUsableAt($now)
            || $session->id === $this->currentUser->identity()->sessionId
            // Not listed to this visitor, so not theirs to close either.
            || ($session->is_impersonation && ! $this->accessChecker->allows(CorePermissions::USERS_IMPERSONATE))
        ) {
            return false;
        }

        $reason = $this->reason($user);
        $this->sessions->revoke($session, $reason, $now);
        $this->events->log(
            AuthEventType::SessionRevoked,
            $user->id,
            [
                'session_id' => $session->id,
                'reason'     => $reason->value,
                'count'      => 1,
            ]
        );

        return true;
    }

    /**
     * Every session of the account, an administrator browsing as the user included: when an
     * account is taken over, no way into it may be left open.
     *
     * @return int Number of sessions closed.
     */
    public function all(User $user): int
    {
        if ($this->isSelf($user)) {
            return $this->signIn->signOutEverywhereElse($user->id, SessionRevocationReason::Logout);
        }

        $closed = $this->sessions->revokeAllFor($user->id, SessionRevocationReason::Admin);

        if ($closed > 0) {
            $this->events->log(
                AuthEventType::SessionRevoked,
                $user->id,
                [
                    'reason' => SessionRevocationReason::Admin->value,
                    'count'  => $closed,
                ]
            );
        }

        return $closed;
    }

    private function reason(User $user): SessionRevocationReason
    {
        return $this->isSelf($user) ? SessionRevocationReason::Logout : SessionRevocationReason::Admin;
    }

    private function isSelf(User $user): bool
    {
        return $user->id === $this->currentUser->id();
    }
}
