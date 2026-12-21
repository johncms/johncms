<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

use Johncms\Users\User;

final readonly class EditProfileContextDTO
{
    public function __construct(
        public User $profileUser,
        public bool $isSelf,
        /** The editor may open the account in the panel, where its nickname, karma and roles are changed. */
        public bool $hasAdminPage,
    ) {
    }
}
