<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Modules\Album\Domain\Enums\TopFilter;

final readonly class AlbumFeedNavigation
{
    public function __construct(private AlbumDiscussionAccess $discussion)
    {
    }

    /** @return list<array{url: string, icon: string, label: string, current: bool, count: ?int}> */
    public function items(?TopFilter $active = null, ?int $recentPhotos = null): array
    {
        $items = [];
        foreach (TopFilter::cases() as $filter) {
            if (
                ($filter->dependsOnComments() && ! $this->discussion->allowsReading())
                || ($filter === TopFilter::MyComments && $active !== $filter)
            ) {
                continue;
            }
            $items[] = [
                'url'     => '/album/top' . ($filter->slug() === null ? '' : '/' . $filter->slug()),
                'icon'    => $filter->icon(),
                'label'   => $filter->title(),
                'current' => $active === $filter,
                'count'   => $filter === TopFilter::New ? $recentPhotos : null,
            ];
        }
        $items[] = ['url' => '/album/users', 'icon' => 'users', 'label' => __('Album owners'), 'current' => false, 'count' => null];

        return $items;
    }
}
