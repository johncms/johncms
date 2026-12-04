<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Profile\Application\UseCases\GetAccountUseCase;
use Johncms\NavChain;

final readonly class AccountController
{
    /** The flash an action of the account leaves for the account page to show. */
    public const string MESSAGE_FLASH = 'profile.account.message';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private GetAccountUseCase $getAccountUseCase,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $account = $this->getAccountUseCase->execute();

        $title = __('My Account');
        $this->navChain->add($title);

        return new ViewResponse(
            '@profile/public/account.twig',
            [
                'title'           => $title,
                'page_title'      => $title,
                'account'         => $account,
                'success_message' => (string) $this->session->getFlash(self::MESSAGE_FLASH),
            ]
        );
    }
}
