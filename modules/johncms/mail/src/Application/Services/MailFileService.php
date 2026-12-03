<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Services;

final readonly class MailFileService
{
    public const ALLOWED_EXTENSIONS = [
        'exe', 'msi',
        'jar', 'jad',
        'sis', 'sisx', 'apk',
        'txt', 'pdf', 'doc', 'docx', 'rtf', 'djvu', 'xls', 'xlsx',
        'jpg', 'jpeg', 'gif', 'png', 'bmp', 'wmf',
        'zip', 'rar', '7z', 'tar', 'gz',
        '3gp', 'avi', 'flv', 'mpeg', 'mp4',
        'mp3', 'amr',
    ];

    /**
     * Format a byte size into a human-readable string.
     */
    public function formatSize(int $size): string
    {
        if ($size >= 1073741824) {
            return round($size / 1073741824 * 100) / 100 . ' Gb';
        }

        if ($size >= 1048576) {
            return round($size / 1048576 * 100) / 100 . ' Mb';
        }

        if ($size >= 1024) {
            return round($size / 1024 * 100) / 100 . ' Kb';
        }

        return $size . ' b';
    }

    /**
     * Parse a client file name into a sanitized base name and extension.
     *
     * @return array{filename: string, fileext: string}
     */
    public function parseFileName(string $clientName): array
    {
        $ext = mb_strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
        $dotPos = mb_strripos($clientName, '.');
        $body = $dotPos === false ? '' : mb_substr($clientName, 0, $dotPos);
        $filename = mb_strtolower(mb_substr(str_replace('.', '_', $body), 0, 38));

        return ['filename' => $filename, 'fileext' => $ext];
    }

    public function isAllowedExtension(string $ext): bool
    {
        return in_array($ext, self::ALLOWED_EXTENSIONS, true);
    }
}
