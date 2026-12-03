<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use InvalidArgumentException;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Modules\Mail\Application\UseCases\BlockUserUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Asked in the dialog of the page the button is on, and leads back there. */
final readonly class BlockUserController
{
    public function __construct(
        private Session $session,
        private BlockUserUseCase $blockUserUseCase,
    ) {
    }

    public function __invoke(Request $request, int $userId): RedirectResponse
    {
        try {
            $this->blockUserUseCase->execute($userId);
            $this->session->flash('message', __('User blocked successfully'));
            $this->session->flash('message_type', 'success');
        } catch (InvalidArgumentException $e) {
            $this->session->flash('message', $e->getMessage());
            $this->session->flash('message_type', 'error');
        }

        return new RedirectResponse(BlocklistReturn::url($request, $userId), Response::HTTP_SEE_OTHER);
    }
}
