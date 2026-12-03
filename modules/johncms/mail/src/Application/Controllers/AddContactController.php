<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\Exceptions\UserNotFoundException;
use Johncms\Modules\Mail\Application\Exceptions\CannotAddYourselfException;
use Johncms\Modules\Mail\Application\Exceptions\ContactAlreadyExistsException;
use Johncms\Modules\Mail\Application\UseCases\AddContactUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetAddContactContextUseCase;
use Johncms\Http\Session;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class AddContactController
{
    public function __construct(
        private NavChain $navChain,
        private GetAddContactContextUseCase $getAddContactContextUseCase,
        private AddContactUseCase $addContactUseCase,
        private Session $session,
    ) {
    }

    public function confirm(int $id): ViewResponse|RedirectResponse
    {
        try {
            $this->getAddContactContextUseCase->execute($id);
        } catch (UserNotFoundException | CannotAddYourselfException | ContactAlreadyExistsException $exception) {
            return $this->back($exception->getMessage(), 'error');
        }

        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add(__('Mail'), '/mail');
        $this->navChain->add(__('Contacts'), '/mail/contacts');
        $this->navChain->add(__('Add Contact'));

        $data = [
            'form_action'     => '/mail/add/' . $id,
            'message'         => __('You really want to add contact?'),
            'back_url'        => '/profile/' . $id,
            'submit_btn_name' => __('Add'),
            'submit_class'    => 'btn-primary',
        ];

        return new ViewResponse(
            '@mail/public/confirm.twig',
            [
                'title'      => __('Add Contact'),
                'page_title' => __('Add Contact'),
                'data'       => $data,
            ]
        );
    }

    public function add(int $id): RedirectResponse
    {
        try {
            $this->addContactUseCase->execute($id);
        } catch (UserNotFoundException | CannotAddYourselfException | ContactAlreadyExistsException $exception) {
            return $this->back($exception->getMessage(), 'error');
        }

        return $this->back(__('User has been added to your contact list'), 'success');
    }

    private function back(string $message, string $type): RedirectResponse
    {
        $this->session->flash('message', $message);
        $this->session->flash('message_type', $type);

        return new RedirectResponse('/mail/contacts', Response::HTTP_SEE_OTHER);
    }
}
