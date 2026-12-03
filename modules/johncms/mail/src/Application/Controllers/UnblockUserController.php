<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\UseCases\UnblockUserUseCase;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class UnblockUserController
{
    public function __construct(
        private Session $session,
        private NavChain $navChain,
        private UnblockUserUseCase $unblockUserUseCase,
    ) {
    }

    public function __invoke(Request $request, int $userId): RedirectResponse|ViewResponse
    {
        if ($request->getMethod() === 'POST') {
            $this->unblockUserUseCase->execute($userId);
            $this->session->flash('message', __('User unblocked successfully'));
            $this->session->flash('message_type', 'success');

            return new RedirectResponse($this->fromChat($request) ? '/mail/' . $userId : '/mail/blocklist', Response::HTTP_SEE_OTHER);
        }

        // Show confirmation page
        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add(__('Mail'), '/mail');
        $this->navChain->add(__('Blacklist'), '/mail/blocklist');
        $this->navChain->add(__('Unblock user'));

        $data = [
            'form_action'     => '/mail/unblock/' . $userId . ($this->fromChat($request) ? '?back=chat' : ''),
            'message'         => __('The user will be able to write to you again.'),
            'back_url'        => $this->fromChat($request) ? '/mail/' . $userId : '/mail/blocklist',
            'submit_btn_name' => __('Unblock'),
            'submit_class'    => 'btn-primary',
        ];

        return new ViewResponse(
            '@mail/public/confirm.twig',
            [
                'title'      => __('Unblock user'),
                'page_title' => __('Unblock user'),
                'data'       => $data,
            ]
        );
    }

    /** The action was asked for from the conversation, so the user returns there. */
    private function fromChat(Request $request): bool
    {
        return $request->queryParam('back') === 'chat';
    }
}
