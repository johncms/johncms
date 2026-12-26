<?php

declare(strict_types=1);

namespace Johncms\Updates;

/**
 * Lets the owner of the site, and nobody else, start an update from public/install/update.php.
 *
 * Nobody can sign in as an administrator before the update, so the page asks for what only the
 * owner can do: create an empty file under a random name in data/. The name belongs to the session
 * of the visitor, so a file the owner created opens the page to the owner alone.
 */
final readonly class UpdateAccessKey
{
    public function __construct(private string $directory = DATA_PATH)
    {
    }

    public function generate(): string
    {
        return 'update-' . bin2hex(random_bytes(16)) . '.txt';
    }

    public function isConfirmed(string $name): bool
    {
        return $this->isValid($name) && is_file($this->path($name));
    }

    public function forget(string $name): void
    {
        if ($this->isConfirmed($name)) {
            unlink($this->path($name));
        }
    }

    /** Whether the name is one of generate(), and not a path into another folder. */
    public function isValid(string $name): bool
    {
        return preg_match('/\Aupdate-[0-9a-f]{32}\.txt\z/', $name) === 1;
    }

    private function path(string $name): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . $name;
    }
}
