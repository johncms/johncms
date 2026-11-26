<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

final readonly class ProfileSection
{
    /**
     * @param string $counterLabel A line shown when there is no preview, e.g. how many items there are.
     * @param array<string, mixed> $previewData
     * @param ?int $count How many items the section holds, for the "all N" link; null shows a plain link.
     */
    public function __construct(
        public string $title,
        public string $icon,
        public string $url,
        public string $counterLabel = '',
        public ?string $previewTemplate = null,
        public array $previewData = [],
        public ?int $count = null,
    ) {
    }
}
