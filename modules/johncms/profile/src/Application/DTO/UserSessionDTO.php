<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

final readonly class UserSessionDTO
{
    public function __construct(
        public int $id,
        public string $ip,
        public string $userAgent,
        public int $lastUsedAt,
        public int $createdAt,
        public int $expiresAt,
        public bool $remember,
        /** Whether this is the device the page is being viewed from. */
        public bool $isCurrent,
        /** How the session was opened, as a phrase: "Signed in through GitHub". */
        public string $signedInWith,
        /** Whether it was opened through a service rather than with a password. */
        public bool $viaService,
        /** The browser and the system, such as "Chrome 120 · Windows"; empty when not recognised. */
        public string $device,
        /** The icon of the kind of device, see DeviceAppearance. */
        public string $deviceIcon,
        /** The tint of its system, such as android or windows; empty for none. */
        public string $deviceTone,
    ) {
    }
}
