<?php

declare(strict_types=1);

namespace Johncms\Auth\Authorization;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\AuthTables;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Database\TransactionManagerInterface;

/**
 * Carries a site coming from 9.9 over to roles: the numeric users.rights becomes role assignments,
 * and the mod_* settings become permissions of the built-in roles.
 *
 * The steps belong together and in this order — the roles have to exist before an account can be
 * given one — and in one transaction: an assignment is what tells that the conversion is done, so
 * a run cut short must not leave one behind.
 */
final readonly class LegacyAccessMigration
{
    private const string LEGACY_COLUMN = 'rights';

    public function __construct(
        private RoleSeeder $seeder,
        private LegacyRightsMigration $rights,
        private ModuleAccessMigration $moduleAccess,
        private SchemaInterface $schema,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /** Whether the site still has the numeric access levels, converted or not. */
    public function hasLegacyLevels(): bool
    {
        return $this->schema->hasColumn('users', self::LEGACY_COLUMN);
    }

    /**
     * Whether nothing has been converted yet: there is staff by the old numbers, and not a single
     * account has a role. The settings are applied by revoking permissions too, so a site that has
     * arranged its roles since must never go through this again on its own.
     */
    public function isPending(): bool
    {
        return $this->hasLegacyLevels()
            && $this->rights->snapshot() !== []
            && ! Capsule::table(AuthTables::USER_ROLES)->exists();
    }

    /**
     * @param array<string, mixed> $config The johncms configuration, as the site has it now.
     * @param bool $reset Redo the accounts that already have roles.
     */
    public function migrate(array $config, bool $reset = false): LegacyAccessMigrationReport
    {
        return $this->transactions->run(
            fn (): LegacyAccessMigrationReport => new LegacyAccessMigrationReport(
                createdRoles:      $this->seeder->seed(),
                accounts:          $this->rights->migrate($reset),
                permissionChanges: $this->moduleAccess->apply($config),
            )
        );
    }
}
