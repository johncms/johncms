<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Users;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\Exceptions\UserEditForbiddenException;
use Johncms\Modules\Admin\Application\Exceptions\UserNotFoundException;
use Johncms\Modules\Admin\Application\Services\AccountSessionMapper;
use Johncms\Modules\Admin\Application\Services\UserCardMapper;
use Johncms\Modules\Admin\Application\UseCases\GetAccountSessionsUseCase;
use Johncms\Modules\Admin\Application\UseCases\GetUserEditUseCase;
use Johncms\Modules\Admin\Application\UseCases\RevokeAccountSessionsUseCase;
use Johncms\NavChain;
use Johncms\Users\User;

/**
 * The devices an account is signed in on, and signing it out of them.
 */
final readonly class UserSessionsController
{
    public function __construct(
        private NavChain $navChain,
        private GetUserEditUseCase $getUser,
        private GetAccountSessionsUseCase $getSessions,
        private RevokeAccountSessionsUseCase $revoke,
        private AccountSessionMapper $mapper,
        private UserCardMapper $card,
        private Session $session,
    ) {
    }

    public function index(int $id): ViewResponse
    {
        try {
            $user = $this->getUser->forSessions($id);
        } catch (UserNotFoundException | UserEditForbiddenException $e) {
            return $this->refused($e);
        }

        $this->navChain->add(__('Users'), '/admin/users');
        $this->navChain->add($user->name, '/admin/users/' . $user->id);
        $this->navChain->add(__('Sessions'));

        return new ViewResponse('@admin/user/sessions.twig', [
            'title'           => $user->name . ' — ' . __('Sessions'),
            'page_title'      => $user->name,
            'usr_menu'        => ['userlist' => true],
            'user'            => $this->card->head($user),
            'tabs'            => $this->card->tabs($user, 'sessions'),
            'sessions'        => $this->mapper->map($user, $this->getSessions->execute($user)),
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }

    public function revoke(int $id, int $sessionId): ViewResponse
    {
        try {
            $user = $this->getUser->forSessions($id);
        } catch (UserNotFoundException | UserEditForbiddenException $e) {
            return $this->refused($e);
        }

        if ($this->revoke->one($user, $sessionId)) {
            $this->session->flash('success_message', __('The session is closed'));
        }

        $this->backTo($user);
    }

    public function revokeAll(int $id): ViewResponse
    {
        try {
            $user = $this->getUser->forSessions($id);
        } catch (UserNotFoundException | UserEditForbiddenException $e) {
            return $this->refused($e);
        }

        $closed = $this->revoke->all($user);

        if ($closed > 0) {
            $this->session->flash('success_message', sprintf(n__('%d session is closed', '%d sessions are closed', $closed), $closed));
        }

        $this->backTo($user);
    }

    private function backTo(User $user): never
    {
        redirect('/admin/users/' . $user->id . '/sessions');
    }

    private function refused(UserNotFoundException | UserEditForbiddenException $e): ViewResponse
    {
        return new ViewResponse(
            '@admin/pages/result.twig',
            [
                'title'      => __('Users'),
                'page_title' => __('Users'),
                'type'       => 'alert-danger',
                'message'    => $e instanceof UserNotFoundException ? __('User does not exists') : __('You cannot change this account'),
                'back_url'   => '/admin/users',
            ],
            $e instanceof UserNotFoundException ? 404 : 403
        );
    }
}
