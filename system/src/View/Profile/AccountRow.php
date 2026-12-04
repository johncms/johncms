<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

final readonly class AccountRow
{
    public function __construct(
        public string $title,
        public string $url,
        public int $count,
        public string $icon = 'folder',
    ) {
    }
}
