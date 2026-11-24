<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

final readonly class ProfileSection
{
    /** @param array<string, mixed> $previewData */
    public function __construct(
        public string $title,
        public string $icon,
        public string $url,
        public string $counterLabel = '',
        public ?string $previewTemplate = null,
        public array $previewData = [],
    ) {
    }
}
