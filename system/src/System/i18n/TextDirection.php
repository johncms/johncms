<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

/**
 * Which way the text of a language runs. The layouts turn the page around and load the mirrored
 * bundle for a language written from right to left.
 */
final class TextDirection
{
    /** The languages of the interface written from right to left. */
    private const array RIGHT_TO_LEFT = ['ar', 'fa', 'ur'];

    public static function isRightToLeft(string $locale): bool
    {
        return in_array($locale, self::RIGHT_TO_LEFT, true);
    }
}
