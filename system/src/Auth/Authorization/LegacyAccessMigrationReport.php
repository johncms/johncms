<?php

declare(strict_types=1);

namespace Johncms\Auth\Authorization;

/** What the conversion of the access system of 9.9 did. */
final readonly class LegacyAccessMigrationReport
{
    /**
     * @param list<string> $createdRoles Slugs of the roles that were missing.
     * @param array<string, array{granted: list<string>, revoked: list<string>}> $permissionChanges Per role slug.
     */
    public function __construct(
        public array $createdRoles,
        public LegacyRightsMigrationReport $accounts,
        public array $permissionChanges,
    ) {
    }
}
