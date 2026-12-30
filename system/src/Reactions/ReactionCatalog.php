<?php

declare(strict_types=1);

namespace Johncms\Reactions;

use Johncms\Smilies\SmiliesMap;

/**
 * The reactions that may be put now: the smilies the settings allow that still exist, in the
 * order of the settings. A smiley that is hidden stays; the code of a deleted one drops out of the
 * list, and its votes are neither shown nor counted until it comes back.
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
        $stills = $this->smilies->stills();
        $reactions = [];
        foreach ($this->settings->allowed() as $code) {
            if (isset($pictures[$code])) {
                $reactions[$code] = new ReactionDTO(
                    code: $code,
                    picture: $pictures[$code],
                    title: trim($code, ':'),
                    still: $stills[$pictures[$code]] ?? $pictures[$code],
                );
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
     * A reaction that is allowed already is among them by the code it was allowed with, though the
     * smiley has been hidden or given another main code since.
     *
     * @return array<string, string> The address of the still picture by the code.
     */
    public function candidates(): array
    {
        $codes = [];
        foreach ($this->all() as $reaction) {
            $codes[$reaction->picture] = $reaction->code;
        }
        foreach ($this->smilies->sets(withAdminSmilies: false) as $set) {
            foreach ($set['smilies'] as $smiley) {
                $codes[$this->smilies->url($smiley['path'])] ??= $smiley['code'];
            }
        }

        $stills = $this->smilies->stills();

        return array_map(static fn (string $picture): string => $stills[$picture] ?? $picture, array_flip($codes));
    }
}
