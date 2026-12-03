<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Services;

/** What a file attached to a personal message may be. */
final readonly class AttachmentRules
{
    /** Used when the configuration names none: documents, pictures, archives and media, nothing to run. */
    public const array DEFAULT_EXTENSIONS = [
        'txt', 'pdf', 'rtf', 'djvu', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'csv',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'bmp',
        'zip', 'rar', '7z', 'tar', 'gz',
        'mp3', 'm4a', 'ogg', 'opus', 'wav', 'flac', 'amr',
        'mp4', 'm4v', 'mov', 'webm', 'mkv', 'avi', '3gp',
    ];

    /** The longest name a file is kept under, in characters. */
    private const int MAX_NAME_LENGTH = 120;

    /** The largest attachment, in bytes; 0 when attachments are off. */
    public function limit(): int
    {
        $moduleLimit = max(0, (int) config('mail.attachment_limit', 5 * 1024 * 1024));
        $siteLimit = max(0, (int) config('johncms.flsz', 0)) * 1024;

        return min($moduleLimit, $siteLimit);
    }

    /** @return list<string> */
    public function extensions(): array
    {
        $configured = config('mail.attachment_extensions', self::DEFAULT_EXTENSIONS);
        $extensions = is_array($configured) ? $configured : self::DEFAULT_EXTENSIONS;

        return array_values(array_unique(array_map(
            static fn (mixed $extension): string => mb_strtolower(ltrim(trim((string) $extension), '.')),
            $extensions,
        )));
    }

    /**
     * The name the file is kept under: the one it came with, without a path, control characters or
     * the excess of a very long name; the extension is kept.
     */
    public function cleanName(string $clientName): string
    {
        $name = basename(str_replace('\\', '/', $clientName));
        $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $name), " .\t");
        if (mb_strlen($name) <= self::MAX_NAME_LENGTH) {
            return $name;
        }

        $extension = $this->extensionOf($name);
        $suffix = $extension === '' ? '' : '.' . $extension;

        return rtrim(mb_substr($name, 0, self::MAX_NAME_LENGTH - mb_strlen($suffix))) . $suffix;
    }

    public function extensionOf(string $name): string
    {
        return mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public function allows(string $extension): bool
    {
        return in_array($extension, $this->extensions(), true);
    }
}
