<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\UseCases\GetBlocklistUseCase;
use Johncms\Modules\ModuleRegistry;
use Johncms\NavChain;

final readonly class BlocklistIndexController
{
    public function __construct(
        private NavChain $navChain,
        private GetBlocklistUseCase $blocklist,
        private Session $session,
        private ModuleRegistry $modules,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        if ($this->modules->isEnabled('johncms/profile')) {
            $this->navChain->add(__('My Account'), '/profile/account');
        }
        $this->navChain->add(__('Messages'), '/mail');
        $this->navChain->add(__('Blacklist'));

        return new ViewResponse('@mail/public/blocklist.twig', [
            'title'        => __('Blacklist'),
            'items'        => $this->blocklist->execute(),
            'message'      => $this->session->getFlash('message') ?? '',
            'message_type' => $this->session->getFlash('message_type') ?? 'success',
        ]);
    }
}
