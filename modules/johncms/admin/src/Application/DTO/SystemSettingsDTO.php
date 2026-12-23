<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

final readonly class SystemSettingsDTO
{
    public function __construct(
        public string $theme,
        public string $email,
        public int $timeShift,
        public string $copyright,
        public string $homeUrl,
        public int $maxFileSize,
        public string $metaTitle,
        public string $metaKeywords,
        public string $metaDescription,
        public string $privacyPolicyUrl,
        public string $termsOfUseUrl,
        public string $personalDataPolicyUrl,
        public string $cookiePolicyUrl,
        // Not a permission of anybody: whether the module has comments at all.
        public bool $albumComments,
        public string $homepageWelcome = '',
        public bool $publicProfiles = false,
        public string $siteShortName = '',
    ) {
    }
}
