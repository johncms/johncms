<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Authorization;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Johncms\Auth\Authorization\DefaultPermissions;
use Johncms\Auth\Authorization\LegacyAccessMigration;
use Johncms\Auth\Authorization\LegacyRightsMigration;
use Johncms\Auth\Authorization\ModuleAccessMigration;
use Johncms\Auth\Authorization\PermissionRegistry;
use Johncms\Auth\Authorization\RoleSeeder;
use Johncms\Auth\AuthTables;
use Johncms\Auth\Infrastructure\Persistence\Repository\EloquentRoleRepository;
use Johncms\Database\EloquentTransactionManager;
use Johncms\Database\Schema\SchemaInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\BootsInMemoryDatabase;
use Tests\Support\RunsMigrations;

final class LegacyAccessMigrationTest extends TestCase
{
    use BootsInMemoryDatabase;
    use RunsMigrations;

    private EloquentRoleRepository $roles;

    protected function setUp(): void
    {
        $this->bootDatabase();
        TranslatorFunctions::register(new Translator());
        $this->migrate('system', 'initial_auth_schema', 'create_role_default_grants_table');
        Capsule::schema()->create('users', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->default('');
            $table->integer('rights')->default(0);
        });
        $this->roles = new EloquentRoleRepository();
    }

    protected function tearDown(): void
    {
        $this->shutdownDatabase();
    }

    public function testAnAdministratorOf99GetsTheRoleAndTheConversionIsOver(): void
    {
        $id = $this->user(9);
        $migration = $this->migration();
        self::assertTrue($migration->isPending());

        $report = $migration->migrate(['mod_forum' => 1]);

        self::assertSame(1, $report->accounts->granted);
        self::assertCount(1, $this->roles->grantedTo($id, time()));
        self::assertNotContains('forum.view', $this->guestPermissions());
        self::assertFalse($migration->isPending());
    }

    public function testASiteWithoutStaffHasNothingToConvert(): void
    {
        $this->user(0);

        self::assertFalse($this->migration()->isPending());
    }

    public function testASiteWithoutTheOldColumnHasNothingToConvert(): void
    {
        self::assertFalse($this->migration(hasColumn: false)->isPending());
    }

    /** An assignment left by a run cut short would tell the next one that there is nothing to do. */
    public function testAFailureLeavesNothingBehind(): void
    {
        $this->user(9);
        $this->user(7);
        Capsule::connection()->unprepared(
            'CREATE TRIGGER refuse_second BEFORE INSERT ON ' . AuthTables::USER_ROLES
            . ' WHEN NEW.user_id = 2 BEGIN SELECT RAISE(ABORT, \'cut short\'); END'
        );
        $migration = $this->migration();

        try {
            $migration->migrate([]);
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('cut short', $exception->getMessage());
        }

        self::assertTrue($migration->isPending());
        self::assertSame(0, Capsule::table(AuthTables::USER_ROLES)->count());
    }

    private function migration(bool $hasColumn = true): LegacyAccessMigration
    {
        $schema = $this->createStub(SchemaInterface::class);
        $schema->method('hasColumn')->willReturn($hasColumn);

        return new LegacyAccessMigration(
            seeder:       new RoleSeeder($this->roles, new DefaultPermissions(new PermissionRegistry())),
            rights:       new LegacyRightsMigration($this->roles),
            moduleAccess: new ModuleAccessMigration($this->roles),
            schema:       $schema,
            transactions: new EloquentTransactionManager(),
        );
    }

    /** @return list<string> */
    private function guestPermissions(): array
    {
        $guest = $this->roles->guestRole();
        self::assertNotNull($guest);

        return $this->roles->permissionsFor([$guest->id]);
    }

    private function user(int $rights): int
    {
        return Capsule::table('users')->insertGetId(['name' => uniqid(), 'rights' => $rights]);
    }
}
