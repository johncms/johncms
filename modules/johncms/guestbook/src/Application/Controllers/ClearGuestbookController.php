<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Controllers;

use Johncms\Modules\Guestbook\Application\UseCases\ClearGuestbookUseCase;
use Johncms\Modules\Guestbook\Domain\Enums\ClearGuestbookPeriod;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPaths;
use Johncms\Http\Request;
use Johncms\Http\Session;

final readonly class ClearGuestbookController
{
    public function __construct(
        private Session $session,
        private ClearGuestbookUseCase $clearUseCase,
    ) {
    }

    public function __invoke(Request $request, bool $adminClub = false): never
    {
        $baseUrl = GuestbookPaths::feed($adminClub);
        $period = ClearGuestbookPeriod::tryFrom($request->bodyInt('period'))
            ?? ClearGuestbookPeriod::OlderThanWeek;

        $this->clearUseCase->execute($adminClub, $period);

        $this->session->flash($baseUrl . 'message', match ($period) {
            ClearGuestbookPeriod::OlderThanWeek => __('All messages older than 1 week were deleted'),
            ClearGuestbookPeriod::OlderThanDay  => __('All messages older than 1 day were deleted'),
            ClearGuestbookPeriod::All           => __('Full clearing is finished'),
        });
        redirect($baseUrl);
    }
}
