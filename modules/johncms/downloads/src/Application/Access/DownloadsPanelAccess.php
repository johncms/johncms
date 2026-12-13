<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Access;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;

/**
 * Whether the public pages offer the visitor the downloads in the panel: the downloads are
 * managed there, and the panel lets in only those who may enter it.
 */
final readonly class DownloadsPanelAccess
{
    public function __construct(
        private AccessCheckerInterface $access,
    ) {
    }

    public function allows(): bool
    {
        return $this->access->allows(DownloadsPermissions::MODERATE) && $this->access->allows(CorePermissions::ADMIN_ACCESS);
    }
}
