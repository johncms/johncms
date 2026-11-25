<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Http\Session;

final readonly class AlbumMessages
{
    private const string KEY = 'album.message';

    public function __construct(private Session $session)
    {
    }

    public function add(string $message): void
    {
        $this->session->flash(self::KEY, $message);
    }

    public function pull(): ?string
    {
        $message = $this->session->getFlash(self::KEY);

        return is_string($message) ? $message : null;
    }
}
