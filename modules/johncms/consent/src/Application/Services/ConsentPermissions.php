<?php

declare(strict_types=1);

namespace Johncms\Modules\Consent\Application\Services;

use Johncms\Auth\Authorization\PermissionDefinition;
use Johncms\Auth\Authorization\PermissionProviderInterface;
use Johncms\Auth\Authorization\SystemRole;

/**
 * Who may change what visitors agree to — the texts of the consents and the cookie banner — and
 * read the log of who agreed to what.
 */
final class ConsentPermissions implements PermissionProviderInterface
{
    public const GROUP = 'consent';

    /** Change the consents and the cookie banner, and read the log of acceptances. */
    public const MANAGE = 'consent.manage';

    public function permissions(): iterable
    {
        return [
            new PermissionDefinition(
                self::MANAGE,
                self::GROUP,
                d__('consent', 'Manage the consents and the cookie banner'),
                d__('consent', 'Consents'),
                [SystemRole::Admin->value]
            ),
        ];
    }
}
