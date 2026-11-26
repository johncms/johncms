<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

/**
 * The latest activity of a member in their profile: what the visitor may see of it.
 */
final readonly class ProfileActivityFeedDTO
{
    /**
     * @param list<array{source: string, title: string, where: string, text: string, url: string, date: string, hidden: bool, timestamp: int}> $items
     * @param ?int $messages How many forum messages there are; null when the forum is closed to the visitor.
     * @param ?int $topics How many topics the member started; null likewise.
     * @param ?int $entries How many guestbook entries there are; null when the guestbook is closed to the visitor.
     */
    public function __construct(
        public string $url,
        public array $items,
        public ?int $messages,
        public ?int $topics,
        public ?int $entries,
    ) {
    }
}
