<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Auth\Session\SessionRevocationReason;
use Johncms\Auth\Session\SignInManager;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Profile\Application\DTO\ChangePasswordCommand;
use Johncms\Modules\Profile\Application\Exceptions\ChangePasswordException;
use Johncms\Modules\Profile\Application\UseCases\ChangePasswordUseCase;
use Johncms\NavChain;

/**
 * The member changes their own password from the account. An administrator changes somebody
 * else's in the panel.
 */
final readonly class ChangePasswordController
{
    private const URL = '/profile/password';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private CurrentUser $currentUser,
        private ChangePasswordUseCase $changePasswordUseCase,
        private SignInManager $signInManager,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->renderForm();
    }

    public function change(Request $request): ViewResponse
    {
        try {
            $this->changePasswordUseCase->execute(new ChangePasswordCommand(
                oldPassword: trim($request->body('oldpass', '')),
                newPassword: trim($request->body('newpass', '')),
                confirmPassword: trim($request->body('newconf', '')),
            ));
        } catch (ChangePasswordException $e) {
            return $this->renderForm($e->getErrors());
        }

        // A changed password closes every other session: whoever knew the old one — including
        // somebody holding a copy of the cookie — is signed out everywhere but here.
        $this->signInManager->signOutEverywhereElse(
            $this->currentUser->id(),
            SessionRevocationReason::PasswordChange
        );

        $this->session->flash(AccountController::MESSAGE_FLASH, __('Password successfully changed'));
        redirect('/profile/account');
    }

    /** @param array<string, list<string>> $errors */
    private function renderForm(array $errors = []): ViewResponse
    {
        $title = __('Change Password');
        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add($title);

        return new ViewResponse(
            '@profile/public/password.twig',
            [
                'title'       => $title,
                'page_title'  => $title,
                'form_action' => self::URL,
                'back_url'    => '/profile/account',
                'errors'      => $errors,
            ]
        );
    }
}
