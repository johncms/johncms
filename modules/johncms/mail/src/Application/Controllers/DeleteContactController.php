<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\Exceptions\ContactNotFoundException;
use Johncms\Modules\Mail\Application\UseCases\DeleteContactUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetDeleteContactContextUseCase;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteContactController
{
    public function __construct(
        private NavChain $navChain,
        private GetDeleteContactContextUseCase $getDeleteContactContextUseCase,
        private DeleteContactUseCase $deleteContactUseCase,
        private Session $session,
    ) {
    }

    public function confirm(int $id): ViewResponse|RedirectResponse
    {
        try {
            $context = $this->getDeleteContactContextUseCase->execute($id);
        } catch (ContactNotFoundException) {
            return $this->back(__('Contact not found'), 'error');
        }

        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add(__('Mail'), '/mail');
        $this->navChain->add(__('Contacts'), '/mail/contacts');
        $this->navChain->add(__('Delete contact'));

        return new ViewResponse('@mail/public/confirm.twig', [
            'title'      => __('Delete contact'),
            'page_title' => __('Delete contact'),
            'data'       => [
                'form_action'     => '/mail/delete-contact/' . $id,
                'message'         => sprintf(
                    __('%s will be removed from your contacts and the conversation will be cleared for you. They keep their copy of it.'),
                    $context->name,
                ),
                'back_url'        => '/mail/contacts',
                'submit_btn_name' => __('Delete'),
            ],
        ]);
    }

    public function delete(int $id): RedirectResponse
    {
        try {
            $this->deleteContactUseCase->execute($id);
        } catch (ContactNotFoundException) {
            return $this->back(__('Contact not found'), 'error');
        }

        return $this->back(__('Contact deleted'), 'success');
    }

    private function back(string $message, string $type): RedirectResponse
    {
        $this->session->flash('message', $message);
        $this->session->flash('message_type', $type);

        return new RedirectResponse('/mail/contacts', Response::HTTP_SEE_OTHER);
    }
}
