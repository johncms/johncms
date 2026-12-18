<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

/**
 * A session of an account, as the staff see it.
 */
final readonly class AccountSessionDTO
{
    /**
     * @param string|null $authProvider     The service the session was opened through, null for any other way in.
     * @param bool        $isCurrent        The session the page is being viewed from.
     * @param int|null    $impersonatorId   The administrator browsing as the user in this session.
     * @param string|null $impersonatorName Null as well when that account is gone.
     */
    public function __construct(
        public int $id,
        public string $ip,
        public string $userAgent,
        public ?string $authProvider,
        public int $createdAt,
        public int $lastUsedAt,
        public int $expiresAt,
        public bool $remember,
        public bool $isCurrent,
        public ?int $impersonatorId,
        public ?string $impersonatorName,
    ) {
    }
}
