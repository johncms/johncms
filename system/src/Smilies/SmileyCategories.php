<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * The names of the categories of the catalogue, the folders under `user/`. A folder put in by
 * hand that has no name here is shown by its own name.
 */
final readonly class SmileyCategories
{
    public function title(string $category): string
    {
        return match ($category) {
            'animals'       => d__('system', 'Animals'),
            'brawl_weapons' => d__('system', 'Brawl, Weapons'),
            'emotions'      => d__('system', 'Emotions'),
            'flowers'       => d__('system', 'Flowers'),
            'food_alcohol'  => d__('system', 'Food, Alcohol'),
            'gestures'      => d__('system', 'Gestures'),
            'holidays'      => d__('system', 'Holidays'),
            'love'          => d__('system', 'Love'),
            'misc'          => d__('system', 'Miscellaneous'),
            'music'         => d__('system', 'Music, Dancing'),
            'sports'        => d__('system', 'Sports'),
            'technology'    => d__('system', 'Technology'),
            default         => ucfirst($category),
        };
    }
}
