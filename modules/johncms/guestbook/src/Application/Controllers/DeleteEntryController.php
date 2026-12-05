<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Controllers;

use Johncms\Modules\Guestbook\Application\Exceptions\GuestbookAccessDeniedException;
use Johncms\Modules\Guestbook\Application\Exceptions\GuestbookEntryNotFoundException;
use Johncms\Modules\Guestbook\Application\UseCases\DeleteGuestbookEntryUseCase;
use Johncms\Modules\Guestbook\Application\UseCases\EnsureGuestbookEntryManageAccessUseCase;
use Johncms\Modules\Guestbook\Application\UseCases\GetGuestbookEntryContextUseCase;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPaths;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Http\Session;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteEntryController
{
    public function __construct(
        private Session $session,
        private GetGuestbookEntryContextUseCase $contextUseCase,
        private EnsureGuestbookEntryManageAccessUseCase $manageAccessUseCase,
        private DeleteGuestbookEntryUseCase $deleteUseCase,
    ) {
    }

    public function __invoke(Request $request, bool $adminClub = false): ViewResponse
    {
        $baseUrl = GuestbookPaths::feed($adminClub);
        $id = $request->bodyInt('id');

        try {
            $entry = $this->contextUseCase->execute($id, $adminClub);
            $this->manageAccessUseCase->execute($entry);
        } catch (GuestbookEntryNotFoundException) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'    => __('Delete message'),
                    'message'  => __('Wrong data'),
                    'type'     => 'alert-danger',
                    'back_url' => $baseUrl,
                ],
                Response::HTTP_NOT_FOUND
            );
        } catch (GuestbookAccessDeniedException) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'    => __('Delete message'),
                    'message'  => __('Wrong data'),
                    'type'     => 'alert-danger',
                    'back_url' => $baseUrl,
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $this->deleteUseCase->execute($entry);
        $this->session->flash($baseUrl . 'message', __('The message was deleted'));
        redirect($baseUrl);
    }
}
