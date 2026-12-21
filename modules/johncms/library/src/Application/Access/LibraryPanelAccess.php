<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Access;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;

/**
 * Whether the public pages offer the visitor the library in the panel: the library is managed
 * there, and the panel lets in only those who may enter it.
 */
final readonly class LibraryPanelAccess
{
    public function __construct(
        private AccessCheckerInterface $access,
    ) {
    }

    public function allows(): bool
    {
        return $this->access->allows(LibraryPermissions::MODERATE) && $this->access->allows(CorePermissions::ADMIN_ACCESS);
    }
}
