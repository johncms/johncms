<?php

declare(strict_types=1);

namespace Johncms\Reactions;

/**
 * The reactions of the site, from the configuration (johncms.reactions): whether they are on,
 * which smilies may be put and in what order, and how many kinds one object shows.
 *
 * The list of the smilies is read whole, never merged with a default: a shorter list saved by the
 * panel would otherwise keep the tail of the longer one.
 */
final readonly class ReactionSettings
{
    /** The smilies offered when the panel has not chosen any: the first is the quick one. */
    public const array DEFAULT_ALLOWED = [
        ':apl:',
        ':lol:',
        ':loveman:',
        ':shok:',
        ':cry:',
        ':zloj:',
        ':hm:',
        ':clapping:',
    ];

    /** The smilies the picker may hold at most: more would not fit in its row. */
    public const int MAX_ALLOWED = 24;

    private const int MAX_KINDS = 8;
    private const int VISIBLE_CHIPS = 6;

    public function enabled(): bool
    {
        return (bool) ($this->config()['enabled'] ?? true);
    }

    /**
     * The codes of the smilies that may be put, in the order the picker shows them.
     *
     * @return list<string>
     */
    public function allowed(): array
    {
        $allowed = $this->config()['allowed'] ?? null;
        if (! is_array($allowed)) {
            return self::DEFAULT_ALLOWED;
        }

        $codes = array_values(array_unique(array_filter($allowed, is_string(...))));

        return array_slice($codes, 0, self::MAX_ALLOWED);
    }

    /** Different reactions one object may hold; a new kind is refused past it. */
    public function maxKinds(): int
    {
        return $this->number('max_kinds', self::MAX_KINDS);
    }

    /** Reactions shown under an object before the rest fold into "+N". */
    public function visibleChips(): int
    {
        return $this->number('visible_chips', self::VISIBLE_CHIPS);
    }

    private function number(string $key, int $default): int
    {
        return max(1, (int) ($this->config()[$key] ?? $default));
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        $config = config('johncms.reactions', []);

        return is_array($config) ? $config : [];
    }
}
