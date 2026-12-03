<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Modules\Mail\Application\UseCases\UnblockUserUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Asked in the dialog of the page the button is on, and leads back there. */
final readonly class UnblockUserController
{
    public function __construct(
        private Session $session,
        private UnblockUserUseCase $unblockUserUseCase,
    ) {
    }

    public function __invoke(Request $request, int $userId): RedirectResponse
    {
        $this->unblockUserUseCase->execute($userId);
        $this->session->flash('message', __('User unblocked successfully'));
        $this->session->flash('message_type', 'success');

        return new RedirectResponse(BlocklistReturn::url($request, $userId), Response::HTTP_SEE_OTHER);
    }
}
