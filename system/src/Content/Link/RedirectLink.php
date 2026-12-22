<?php

declare(strict_types=1);

namespace Johncms\Content\Link;

/**
 * A link through /redirect/?url=, the page that warned about leaving the site. The conversion of
 * the BBCode wrote such links into the texts; nothing writes them now.
 */
final class RedirectLink
{
    /** Any host: the site may have been called otherwise when the text was written. */
    private const string PATTERN = '~^(?:(?:https?:)?//[^/?#]+)?/redirect/?\?url=(.+)$~is';

    /**
     * The address the link leads to, or null when it is no such link. The text is already cleaned
     * by then, so only an address safe in a link is answered.
     */
    public static function target(string $href): ?string
    {
        if (preg_match(self::PATTERN, $href, $matches) !== 1) {
            return null;
        }

        // Some addresses were escaped for HTML before they were encoded.
        $target = trim(str_replace('&amp;', '&', urldecode($matches[1])));
        if (preg_match('~^(?:(?:https?|ftp):)?//[^/]~i', $target) !== 1) {
            return null;
        }

        $unsafe = mb_check_encoding($target, 'UTF-8') ? '~[\x00-\x20\x7F"<>\\\\]~' : '~[\x00-\x20\x7F-\xFF"<>\\\\]~';

        return preg_replace_callback($unsafe, static fn (array $byte): string => rawurlencode($byte[0]), $target);
    }
}
