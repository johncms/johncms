<?php

declare(strict_types=1);

namespace Johncms\Reactions;

use Johncms\Smilies\SmiliesMap;

/**
 * The reactions that may be put now: the smilies the settings allow whose pictures still exist,
 * in the order of the settings. A code whose picture was taken away drops out of the list, and its
 * votes are neither shown nor counted until it comes back.
 */
final readonly class ReactionCatalog
{
    public function __construct(
        private ReactionSettings $settings,
        private SmiliesMap $smilies,
    ) {
    }

    /**
     * By the code, in the order of the picker.
     *
     * @return array<string, ReactionDTO>
     */
    public function all(): array
    {
        // The smilies of the staff are left out: a reaction is open to every member.
        $pictures = $this->smilies->get()['usr'];
        $reactions = [];
        foreach ($this->settings->allowed() as $code) {
            if (isset($pictures[$code])) {
                $reactions[$code] = new ReactionDTO(code: $code, picture: '/' . $pictures[$code], title: trim($code, ':'));
            }
        }

        return $reactions;
    }

    public function find(string $code): ?ReactionDTO
    {
        return $this->all()[$code] ?? null;
    }

    /** The quick reaction, put by a double click on an object; null when none is allowed. */
    public function quick(): ?ReactionDTO
    {
        $all = $this->all();

        return $all === [] ? null : reset($all);
    }

    /**
     * Every smiley a member could be offered, for the panel to choose the reactions from.
     *
     * @return array<string, string> The address of the picture by the code, the Latin codes only.
     */
    public function candidates(): array
    {
        $candidates = [];
        foreach ($this->smilies->get()['usr'] as $code => $path) {
            // The Cyrillic spelling of a code draws the same picture: one entry per picture.
            if (! isset($candidates[$path]) && preg_match('/^:[a-z0-9_()]+:?$/i', $code) === 1) {
                $candidates[$path] = $code;
            }
        }

        return array_combine(array_values($candidates), array_map(static fn (string $path): string => '/' . $path, array_keys($candidates)));
    }
}
