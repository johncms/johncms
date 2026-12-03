<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The mailbox of 9.x had separate incoming and outgoing lists and a page per correspondent. Their
 * addresses lead to the conversations that replaced them.
 */
final readonly class LegacyMailRedirectController
{
    public function mailbox(): RedirectResponse
    {
        return new RedirectResponse('/mail', Response::HTTP_MOVED_PERMANENTLY);
    }

    public function conversation(int $id): RedirectResponse
    {
        return new RedirectResponse('/mail/' . $id, Response::HTTP_MOVED_PERMANENTLY);
    }
}
