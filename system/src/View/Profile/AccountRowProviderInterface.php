<?php

declare(strict_types=1);

namespace Johncms\View\Profile;

interface AccountRowProviderInterface
{
    public function accountRow(): ?AccountRow;
}
