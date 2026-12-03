<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\UseCases\BlockUserUseCase;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class BlockUserController
{
    public function __construct(
        private Session $session,
        private NavChain $navChain,
        private BlockUserUseCase $blockUserUseCase,
    ) {
    }

    public function __invoke(Request $request, int $userId): RedirectResponse|ViewResponse
    {
        if ($request->getMethod() === 'POST') {
            try {
                $this->blockUserUseCase->execute($userId);
                $this->session->flash('message', __('User blocked successfully'));
                $this->session->flash('message_type', 'success');
            } catch (\InvalidArgumentException $e) {
                $this->session->flash('message', $e->getMessage());
                $this->session->flash('message_type', 'error');
            }

            return new RedirectResponse($this->fromChat($request) ? '/mail/' . $userId : '/mail/blocklist', Response::HTTP_SEE_OTHER);
        }

        // Show confirmation page
        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add(__('Mail'), '/mail');
        $this->navChain->add(__('Blacklist'), '/mail/blocklist');
        $this->navChain->add(__('Block user'));

        $data = [
            'form_action'     => '/mail/block/' . $userId . ($this->fromChat($request) ? '?back=chat' : ''),
            'message'         => __('The user will not be able to write to you, and you will not be able to write to them until you unblock them.'),
            'back_url'        => $this->fromChat($request) ? '/mail/' . $userId : '/profile/' . $userId . '/',
            'submit_btn_name' => __('Block'),
        ];

        return new ViewResponse(
            '@mail/public/confirm.twig',
            [
                'title'      => __('Block user'),
                'page_title' => __('Block user'),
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
