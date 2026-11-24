<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

interface ProfileSectionProviderInterface
{
    public function profileSection(int $ownerId): ?ProfileSection;
}
