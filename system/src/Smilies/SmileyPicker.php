<?php

declare(strict_types=1);

namespace Johncms\Smilies;

use Johncms\System\i18n\LocalizedText;

/**
 * The smilies a visitor is offered, set by set: the ones a member picked, then the sets of the
 * site in their order, those of the staff only to whom they are allowed.
 *
 * A smiley is offered by its main code; the other codes, which draw the same picture, come along
 * as aliases.
 */
final readonly class SmileyPicker
{
    public const string OWN = 'my';

    public function __construct(
        private SmiliesMap $map,
        private LocalizedText $localizedText,
    ) {
    }

    /**
     * @param list<string> $own The smilies a member picked (SmileyCodeFormat::toKey()).
     * @return list<SmileySetDTO>
     */
    public function sets(bool $withAdminSmilies, array $own = []): array
    {
        $sets = [];
        foreach ($this->map->sets($withAdminSmilies) as $set) {
            $sets[] = new SmileySetDTO(
                id: (string) $set['id'],
                title: $this->localizedText->pick($set['names']),
                smilies: array_map(
                    fn (array $smiley): SmileyDTO => new SmileyDTO(
                        code: $smiley['code'],
                        url: $this->map->url($smiley['path']),
                        aliases: $smiley['aliases'],
                        still: $smiley['still'] === null ? null : $this->map->url($smiley['still']),
                    ),
                    $set['smilies'],
                ),
            );
        }

        $picked = $this->picked($sets, $own);
        if ($picked !== []) {
            array_unshift($sets, new SmileySetDTO(id: self::OWN, title: d__('system', 'My smilies'), smilies: $picked));
        }

        return $sets;
    }

    /**
     * A short sum of what sets() would give for the same arguments, whatever the language: it
     * changes whenever the list does.
     *
     * @param list<string> $own
     */
    public function fingerprint(bool $withAdminSmilies, array $own = []): string
    {
        return hash('xxh3', serialize([$this->map->sets($withAdminSmilies), $own]));
    }

    /**
     * The smilies a member picked, in their order. One that is hidden or deleted, or is of the
     * staff and no longer allowed, is left out. A smiley picked by a former code is found.
     *
     * @param list<SmileySetDTO> $sets
     * @param list<string>       $own
     * @return list<SmileyDTO>
     */
    private function picked(array $sets, array $own): array
    {
        $byCode = [];
        foreach ($sets as $set) {
            foreach ($set->smilies as $smiley) {
                $byCode += array_fill_keys([$smiley->code, ...$smiley->aliases], $smiley);
            }
        }

        $picked = [];
        foreach ($own as $key) {
            $smiley = $byCode[SmileyCodeFormat::fromKey($key)] ?? null;
            if ($smiley !== null) {
                $picked[$smiley->code] = $smiley;
            }
        }

        return array_values($picked);
    }
}
