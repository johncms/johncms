<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

use Johncms\View\Profile\ProfileSection;

/**
 * The lower part of a profile: the activity feed and the blocks of the sections beside it.
 */
final readonly class ProfileSectionsDTO
{
    /** @param list<ProfileSection> $sections */
    public function __construct(
        public ?ProfileActivityFeedDTO $activity,
        public array $sections,
    ) {
    }
}
