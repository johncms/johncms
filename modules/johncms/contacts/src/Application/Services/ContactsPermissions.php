<?php

declare(strict_types=1);

namespace Johncms\Modules\Contacts\Application\Services;

use Johncms\Auth\Authorization\PermissionDefinition;
use Johncms\Auth\Authorization\PermissionProviderInterface;
use Johncms\Auth\Authorization\SystemRole;

/**
 * Who may change the contacts of the site and read what visitors sent through the form — their
 * names, addresses and words, which is more than opening the panel is meant to grant.
 */
final class ContactsPermissions implements PermissionProviderInterface
{
    public const GROUP = 'contacts';

    /** Change the contacts of the site and read the messages sent through the form. */
    public const MANAGE = 'contacts.manage';

    public function permissions(): iterable
    {
        return [
            new PermissionDefinition(
                self::MANAGE,
                self::GROUP,
                d__('contacts', 'Change the contacts and read the messages of visitors'),
                d__('contacts', 'Contacts'),
                [SystemRole::Admin->value]
            ),
        ];
    }
}
