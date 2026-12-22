<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

use Johncms\View\Profile\PublicProfileBlock;

/**
 * Everything guests are told about a member. A field is added here on purpose, never by handing
 * over the account: what members wrote about themselves was written for members.
 */
final readonly class PublicProfileDTO
{
    /** @param list<PublicProfileBlock> $blocks */
    public function __construct(
        public int $id,
        public string $name,
        public string $rightsName,
        public int $registeredAt,
        public string $registered,
        public int $yearsOnSite,
        public int $daysOnSite,
        /** The address of the avatar; empty when the member has none. */
        public string $avatarUrl,
        public array $blocks,
        public string $status,
        /** Null while the reactions of the site are off. */
        public ?int $reactions,
        public int $comments,
        /** The votes; null while the karma of the site is off. */
        public ?int $karmaPlus,
        public ?int $karmaMinus,
        /** Null when the member keeps the details for members. */
        public ?PublicProfileDetailsDTO $details,
    ) {
    }
}
