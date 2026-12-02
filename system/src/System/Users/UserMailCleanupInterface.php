<?php

declare(strict_types=1);

namespace Johncms\System\Users;

interface UserMailCleanupInterface
{
    public function removeMail(int $userId): void;
}
