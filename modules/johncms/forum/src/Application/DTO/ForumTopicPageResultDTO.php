<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\DTO;

use Johncms\Modules\Forum\Domain\Models\ForumMessage;

final readonly class ForumTopicPageResultDTO
{
    /**
     * @param array<string, mixed> $viewData
     * @param string                $firstPageUrl The absolute address of the topic without a page: what the topic is known by.
     * @param ForumMessage|null     $firstPost    The first post a guest sees, whatever page is open.
     */
    public function __construct(
        public array $viewData,
        public string $canonical,
        public string $title,
        public string $firstPageUrl = '',
        public ?ForumMessage $firstPost = null,
    ) {
    }
}
