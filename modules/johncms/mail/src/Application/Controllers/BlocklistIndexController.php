<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\UseCases\GetContactListUseCase;
use Johncms\NavChain;

final readonly class BlocklistIndexController
{
    public function __construct(
        private NavChain $navChain,
        private GetContactListUseCase $contacts,
        private Session $session,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add(__('Mail'), '/mail');
        $this->navChain->add(__('Blacklist'));

        return new ViewResponse('@mail/public/blocklist.twig', [
            'title'        => __('Blacklist'),
            'items'        => $this->contacts->getBlocklist(),
            'message'      => $this->session->getFlash('message') ?? '',
            'message_type' => $this->session->getFlash('message_type') ?? 'success',
        ]);
    }
}
