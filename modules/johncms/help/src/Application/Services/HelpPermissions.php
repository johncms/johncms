<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Services;

use Johncms\Auth\Authorization\PermissionDefinition;
use Johncms\Auth\Authorization\PermissionProviderInterface;
use Johncms\Auth\Authorization\SystemRole;

final class HelpPermissions implements PermissionProviderInterface
{
    public const string GROUP = 'help';

    /** Change the sets of avatars the members choose from. */
    public const string MANAGE_AVATARS = 'help.avatars.manage';

    public function permissions(): iterable
    {
        return [
            new PermissionDefinition(
                self::MANAGE_AVATARS,
                self::GROUP,
                d__('help', 'Manage the catalogue of avatars'),
                d__('help', 'Information, FAQ'),
                [SystemRole::Admin->value]
            ),
        ];
    }
}
