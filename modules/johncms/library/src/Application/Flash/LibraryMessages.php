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

    /** @param string $type success or error, as the toast of the theme takes it. */
    public function add(string $message, string $type = 'success'): void
    {
        $this->session->flash(self::KEY, ['text' => $message, 'type' => $type]);
    }

    /**
     * The message waiting for this page, null when there is none; it is shown once.
     *
     * @return array{text: string, type: string}|null
     */
    public function pull(): ?array
    {
        $message = $this->session->getFlash(self::KEY);

        return is_array($message) ? ['text' => (string) ($message['text'] ?? ''), 'type' => (string) ($message['type'] ?? 'success')] : null;
    }
}
