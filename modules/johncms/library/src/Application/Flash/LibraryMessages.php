<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Flash;

use Johncms\Http\Session;

/**
 * The result of an action of the library, carried over the redirect and shown as a toast by the
 * page the visitor lands on.
 */
final readonly class LibraryMessages
{
    private const string KEY = 'library.message';

    public function __construct(
        private Session $session,
    ) {
    }

    public function add(string $message): void
    {
        $this->session->flash(self::KEY, $message);
    }

    /** The message waiting for this page, empty when there is none; it is shown once. */
    public function pull(): string
    {
        return (string) ($this->session->getFlash(self::KEY) ?? '');
    }
}
