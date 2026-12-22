<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Services;

use Johncms\Modules\Profile\Application\DTO\PublicProfileDTO;

/**
 * What a search result and the preview of a link say about the card of a member. The nickname
 * comes first: it is what a member is looked for by.
 */
final readonly class PublicProfileMeta
{
    public function title(PublicProfileDTO $profile): string
    {
        return sprintf(
            $profile->blocks === [] ? __('%s — member profile') : __('%s — profile and publications'),
            $profile->name
        );
    }

    /** The role, the registration and the numbers of the works, so that every card has its own. */
    public function description(PublicProfileDTO $profile): string
    {
        $sentences = [
            $profile->rightsName === '' ? $profile->name : $profile->name . ' — ' . $profile->rightsName,
            sprintf(__('On the site since %s'), $profile->registered),
        ];

        $figures = [];
        foreach ($profile->blocks as $block) {
            foreach ($block->figures as $figure) {
                $figures[] = $figure['count'] . ' ' . $figure['label'];
            }
        }
        if ($figures !== []) {
            $sentences[] = implode(', ', $figures);
        }

        return implode('. ', $sentences) . '.';
    }
}
