<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

/**
 * How an account is opened. Who may open one is a permission of the guest role.
 */
final readonly class RegistrationSettingsDTO
{
    public function __construct(
        public bool $emailRequired,
        public bool $emailConfirmation,
        public bool $moderation,
    ) {
    }
}
