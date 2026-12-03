<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\UseCases\GetContactListUseCase;
use Johncms\NavChain;

final readonly class ContactController
{
    public function __construct(
        private NavChain $navChain,
        private GetContactListUseCase $getContactListUseCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private Session $session,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $pagination = $this->paginationFactory->create($this->getContactListUseCase->count());
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }

        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add(__('Mail'), '/mail');
        $this->navChain->add(__('Contacts'));
        $meta = new PageMeta(__('Contacts'), $pagination->getCurrentPage());

        return new ViewResponse('@mail/public/contacts.twig', [
            'title'        => $meta->title,
            'description'  => $meta->description,
            'items'        => $this->getContactListUseCase->getPage($pagination->getPerPage(), $pagination->getOffset()),
            'total'        => $pagination->getTotal(),
            'pagination'   => $pagination->render(),
            'message'      => $this->session->getFlash('message') ?? '',
            'message_type' => $this->session->getFlash('message_type') ?? 'success',
        ]);
    }
}
