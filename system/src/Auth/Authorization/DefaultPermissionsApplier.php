<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Auth\Authorization;

/**
 * Brings the roles of an existing installation up to the default matrix.
 *
 * Each default is given to a role once, and the role remembers it. A permission that arrives with
 * an update is granted; one the site took away stays taken away, because the role already had it
 * once. Nothing is ever revoked here.
 *
 * A role the site added itself is not touched at all: the defaults say nothing about it.
 */
final readonly class DefaultPermissionsApplier
{
    public function __construct(
        private RoleRepositoryInterface $roles,
        private DefaultPermissions $defaults,
    ) {
    }

    /**
     * @return array<string, list<string>> The keys that were granted, per role slug; roles that
     *                                     needed nothing are absent.
     */
    public function apply(): array
    {
        $granted = [];

        foreach ($this->defaults->all() as $slug => $defaults) {
            $role = $this->roles->findBySlug($slug);

            if ($role === null) {
                continue;
            }

            $new = array_values(array_diff($defaults, $this->roles->grantedDefaults($role->id)));

            if ($new === []) {
                continue;
            }

            $current = $this->roles->permissionsFor([$role->id]);
            $missing = array_values(array_diff($new, $current));

            if ($missing !== []) {
                $this->roles->setPermissions($role->id, [...$current, ...$missing]);
                $granted[$slug] = $missing;
            }

            $this->roles->rememberGrantedDefaults($role->id, $new);
        }

        return $granted;
    }
}
