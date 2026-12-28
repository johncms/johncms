<?php

declare(strict_types=1);

namespace Johncms\Smilies;

use Johncms\Utils\Transliterator;

/**
 * How the code of a smiley is written: a name between colons, `:kot:`, or a short sign after a
 * colon, `:D`.
 */
final class SmileyCodeFormat
{
    public const int MAX_LENGTH = 50;

    /** A code as it is typed into the form: a bare name is put between the colons. */
    public static function normalize(string $typed): string
    {
        $typed = trim($typed);

        return $typed === '' || str_contains($typed, ':') ? $typed : ':' . $typed . ':';
    }

    /**
     * Whether a new code may be given. The codes are looked for in a finished text, its markup
     * included in some places, so a sign may hold nothing an address or an entity is made of.
     */
    public static function isValid(string $code): bool
    {
        return mb_strlen($code) <= self::MAX_LENGTH
            && preg_match('~^:(?:[\p{L}\p{N}_+\-]+:|[^\s\p{N}/\\\\:;<>&"\']{1,8})$~u', $code) === 1;
    }

    /** The code for a file: its name in Latin letters, without what a code may not hold. */
    public static function fromFileName(string $fileName): string
    {
        $name = Transliterator::toLatin(pathinfo($fileName, PATHINFO_FILENAME));
        $name = trim((string) preg_replace('/[^\p{L}\p{N}_\-]+/u', '_', mb_scrub($name)), '_');

        return ':' . ($name === '' ? 'smiley' : mb_substr($name, 0, 32)) . ':';
    }

    /** The same code with a number: `:kisa:` becomes `:kisa2:`. */
    public static function numbered(string $code, int $number): string
    {
        return self::isNamed($code) ? mb_substr($code, 0, min(mb_strlen($code) - 1, self::MAX_LENGTH - 6)) . $number . ':' : $code . $number;
    }

    /**
     * The code itself, or the same with the first number that leaves it free.
     *
     * @param callable(string): bool $isTaken
     */
    public static function firstFree(string $code, callable $isTaken): string
    {
        $free = $code;
        for ($number = 2; $isTaken($free); $number++) {
            $free = self::numbered($code, $number);
        }

        return $free;
    }

    /** The code in Cyrillic letters, drawn as the same picture; null when it has no such spelling. */
    public static function cyrillic(string $code): ?string
    {
        if (! self::isNamed($code)) {
            return null;
        }

        $cyrillic = Transliterator::toCyrillic($code);

        return $cyrillic === $code ? null : $cyrillic;
    }

    /** What the set of a member keeps: the name of a named smiley, the whole code of a sign. */
    public static function toKey(string $code): string
    {
        return self::isNamed($code) ? substr($code, 1, -1) : $code;
    }

    public static function fromKey(string $key): string
    {
        return str_starts_with($key, ':') ? $key : ':' . $key . ':';
    }

    private static function isNamed(string $code): bool
    {
        return strlen($code) > 2 && str_starts_with($code, ':') && str_ends_with($code, ':');
    }
}
