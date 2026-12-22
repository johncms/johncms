<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Services;

use Johncms\Modules\Profile\Application\DTO\PublicProfileDTO;
use Johncms\Seo\StructuredData;

/**
 * The card of a member as a ProfilePage of schema.org: the page the author of a post leads to.
 */
final readonly class PublicProfileStructuredData
{
    public function __construct(private StructuredData $structuredData)
    {
    }

    /**
     * @param string $url       Absolute address of the card.
     * @param string $avatarUrl Absolute address of the avatar; empty when there is none.
     */
    public function describe(PublicProfileDTO $profile, string $url, string $avatarUrl): void
    {
        $person = [
            '@type'      => 'Person',
            'name'       => $profile->name,
            'identifier' => (string) $profile->id,
            'url'        => $url,
        ];
        if ($avatarUrl !== '') {
            $person['image'] = $avatarUrl;
        }

        $written = 0;
        foreach ($profile->blocks as $block) {
            $written += $block->written;
        }
        if ($written > 0) {
            $person['agentInteractionStatistic'] = [
                '@type'                => 'InteractionCounter',
                'interactionType'      => 'https://schema.org/WriteAction',
                'userInteractionCount' => $written,
            ];
        }

        $page = ['@type' => 'ProfilePage', 'url' => $url];
        if ($profile->registeredAt > 0) {
            $page['dateCreated'] = date(DATE_ATOM, $profile->registeredAt);
        }

        $this->structuredData->add($page + ['mainEntity' => $person]);
    }
}
