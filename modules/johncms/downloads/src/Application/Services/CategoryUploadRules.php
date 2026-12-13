<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

/**
 * Which files the members may upload into a category: the extensions a category may allow, and
 * how its list is written. The upload reads the list split by ", ", so it is stored that way.
 */
final class CategoryUploadRules
{
    public const array EXTENSIONS = [
        'mp4', 'rar', 'zip', 'pdf', 'nth', 'txt', 'tar', 'gz',
        'jpg', 'jpeg', 'gif', 'png', 'bmp', '3gp', 'mp3', 'mpg',
        'thm', 'jad', 'jar', 'cab', 'sis', 'sisx', 'exe', 'msi',
        'apk', 'djvu', 'fb2', 'webm', 'avi', 'mov', 'aac', 'm4a',
    ];

    /**
     * The extensions of a list typed by hand, lower-cased and each once.
     *
     * @return list<string>
     */
    public static function parse(string $list): array
    {
        $extensions = array_map(static fn (string $value): string => strtolower(trim($value, " \t.")), explode(',', $list));

        return array_values(array_unique(array_filter($extensions, static fn (string $value): bool => $value !== '')));
    }

    /**
     * @param list<string> $extensions
     * @return list<string>
     */
    public static function unknown(array $extensions): array
    {
        return array_values(array_diff($extensions, self::EXTENSIONS));
    }

    /**
     * @param list<string> $extensions
     */
    public static function format(array $extensions): string
    {
        return implode(', ', $extensions);
    }
}
