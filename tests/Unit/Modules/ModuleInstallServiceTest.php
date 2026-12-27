<?php

declare(strict_types=1);

namespace Tests\Unit\Modules;

use Illuminate\Support\Collection;
use Johncms\Auth\Authorization\DefaultPermissions;
use Johncms\Auth\Authorization\DefaultPermissionsApplier;
use Johncms\Auth\Authorization\PermissionRegistry;
use Johncms\Auth\Authorization\RolePermissionPurger;
use Johncms\Auth\Authorization\RoleRepositoryInterface;
use Johncms\Database\Migrations\MigrationFile;
use Johncms\Database\Migrations\MigrationRunnerInterface;
use Johncms\Modules\Manifest\ModuleManifest;
use Johncms\Modules\Manifest\ModuleRequirements;
use Johncms\Modules\ModuleAssetPublisher;
use Johncms\Modules\ModuleCacheInvalidator;
use Johncms\Modules\ModuleInstallService;
use Johncms\Modules\ModuleRegistry;
use Johncms\Modules\ModuleRepositoryInterface;
use Johncms\Modules\ModuleStateRecord;
use Johncms\Modules\ModuleStateStore;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The operations themselves. What they refuse is as much the point as what they do: every refusal
 * here is a site that would otherwise be left half-working, with no obvious way back.
 */
final class ModuleInstallServiceTest extends TestCase
{
    private string $root;

    private string $stateFile;

    /** @var list<string> */
    private array $irreversibleMigrations = [];

    /** When set, the migrator throws instead of running: the failure halfway an install must survive. */
    private ?string $migrationFailure = null;

    /** The modules on disk, as the last service() built them: a test that checks the registry needs the same view. */
    private ?ModuleRepositoryInterface $repository = null;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DS . 'johncms-lifecycle-' . uniqid() . DS;
        mkdir($this->root, 0o777, true);
        $this->stateFile = $this->root . 'state.php';
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testInstallingRecordsTheModuleAndRunsItsMigrations(): void
    {
        $service = $this->service(['vasya/blog' => []]);

        $result = $service->install('vasya/blog');

        self::assertTrue($result->isSuccessful());
        self::assertSame(['run', 'blog'], $this->migratorCalls[0] ?? []);

        $record = (new ModuleStateStore($this->stateFile))->find('vasya/blog');
        self::assertNotNull($record);
        self::assertTrue($record->installed);
        self::assertTrue($record->enabled);
        self::assertSame('blog', $record->alias);
    }

    public function testAModuleThatIsNotOnDiskCannotBeInstalled(): void
    {
        $result = $this->service([])->install('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('no module "vasya/blog" in the modules directory', (string) $result->error());
    }

    public function testAModuleIsNotInstalledTwice(): void
    {
        $service = $this->service(['vasya/blog' => []], state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog')]);

        $result = $service->install('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('already installed', (string) $result->error());
    }

    /**
     * The alias is a Twig namespace, a translation domain and the name of a migration source. Two
     * modules holding one would each get half of the other's templates and messages.
     */
    public function testAModuleWhoseAliasIsTakenCannotBeInstalled(): void
    {
        $service = $this->service(
            ['vasya/blog' => [], 'petya/blog' => []],
            state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog')],
        );

        $result = $service->install('petya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('already held by the module "vasya/blog"', (string) $result->error());
    }

    public function testAModuleThisSiteCannotRunIsNotInstalled(): void
    {
        $service = $this->service(['vasya/blog' => ['requires' => new ModuleRequirements(johncms: '^99.0')]]);

        $result = $service->install('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('Requires JohnCMS ^99.0', (string) $result->error());
    }

    public function testSwitchingOffKeepsTheDataAndSwitchingOnBringsTheModuleBack(): void
    {
        $service = $this->service(['vasya/blog' => []], state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog')]);

        self::assertTrue($service->disable('vasya/blog')->isSuccessful());
        self::assertFalse((new ModuleStateStore($this->stateFile))->find('vasya/blog')?->enabled);
        self::assertSame([], $this->migratorCalls, 'Switching off touches no migrations.');

        self::assertTrue($service->enable('vasya/blog')->isSuccessful());
        self::assertTrue((new ModuleStateStore($this->stateFile))->find('vasya/blog')?->enabled);
    }

    public function testAModuleAnotherOneNeedsCannotBeSwitchedOff(): void
    {
        $service = $this->service(
            [
                'vasya/core' => [],
                'vasya/blog' => ['requires' => new ModuleRequirements(modules: ['vasya/core' => '^1.0'])],
            ],
            state: [
                'vasya/core' => new ModuleStateRecord('vasya/core', 'core', version: '1.0.0'),
                'vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog', version: '1.0.0'),
            ],
        );

        $result = $service->disable('vasya/core');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('is needed by: vasya/blog', (string) $result->error());
    }

    /** A module that is off has nothing left to break, but its tables may refer to the other one. */
    public function testAModuleIsSwitchedOffAfterTheOneThatNeedsItButNotRemoved(): void
    {
        $service = $this->service(
            [
                'vasya/core' => [],
                'vasya/blog' => ['requires' => new ModuleRequirements(modules: ['vasya/core' => '^1.0'])],
            ],
            state: [
                'vasya/core' => new ModuleStateRecord('vasya/core', 'core', version: '1.0.0'),
                'vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog', version: '1.0.0'),
            ],
        );

        self::assertTrue($service->disable('vasya/blog')->isSuccessful());
        self::assertTrue($service->disable('vasya/core')->isSuccessful());

        self::assertStringContainsString('is needed by: vasya/blog', (string) $service->uninstall('vasya/core')->error());
        self::assertFalse($service->enable('vasya/blog')->isSuccessful(), 'What it requires is off.');

        self::assertTrue($service->enable('vasya/core')->isSuccessful());
        self::assertTrue($service->enable('vasya/blog')->isSuccessful());
    }

    public function testASystemModuleCannotBeSwitchedOffOrRemoved(): void
    {
        $service = $this->service(
            ['johncms/admin' => ['system' => true]],
            state: ['johncms/admin' => new ModuleStateRecord('johncms/admin', 'admin')],
        );

        self::assertStringContainsString('system module', (string) $service->disable('johncms/admin')->error());
        self::assertStringContainsString('system module', (string) $service->uninstall('johncms/admin')->error());
    }

    public function testUninstallingKeepsTheDataUnlessAskedToPurge(): void
    {
        $service = $this->service(['vasya/blog' => []], state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog')]);

        $result = $service->uninstall('vasya/blog');

        self::assertTrue($result->isSuccessful());
        self::assertSame([], $this->migratorCalls, 'Without --purge nothing is rolled back.');
        self::assertNull((new ModuleStateStore($this->stateFile))->find('vasya/blog'));
    }

    public function testPurgingUndoesEveryMigrationOfTheModule(): void
    {
        $service = $this->service(['vasya/blog' => []], state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog')]);

        self::assertTrue($service->uninstall('vasya/blog', purge: true)->isSuccessful());
        self::assertSame(['rollback', 'blog'], $this->migratorCalls[0] ?? []);
    }

    /**
     * Rolling a module back to the middle of its own history leaves a schema nobody can describe,
     * so the refusal has to come before anything is undone.
     */
    public function testAModuleThatCannotUndoItsMigrationsIsNotPurged(): void
    {
        $service = $this->service(['vasya/blog' => []], state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog')]);
        $this->irreversibleMigrations = ['add_blog_counter'];

        $result = $service->uninstall('vasya/blog', purge: true);

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('does not say how to undo add_blog_counter', (string) $result->error());
        self::assertSame([], $this->migratorCalls, 'Nothing was rolled back.');
        self::assertNotNull(
            (new ModuleStateStore($this->stateFile))->find('vasya/blog'),
            'The module is still installed, because its data is still there.'
        );
    }

    public function testUpdatingRunsTheMigrationsAndRecordsTheNewVersion(): void
    {
        $service = $this->service(
            ['vasya/blog' => ['version' => '2.0.0']],
            state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog', version: '1.0.0')],
        );

        self::assertTrue($service->update('vasya/blog')->isSuccessful());
        self::assertSame(['run', 'blog'], $this->migratorCalls[0] ?? []);
        self::assertSame('2.0.0', (new ModuleStateStore($this->stateFile))->find('vasya/blog')?->version);
    }

    /**
     * The alias names the migrations of the module and the namespace of its templates. A new
     * version that renames it is not an update — it is a different module wearing the same key.
     */
    public function testAnUpdateThatRenamesTheAliasIsRefused(): void
    {
        $service = $this->service(
            ['vasya/blog' => ['alias' => 'renamed', 'version' => '2.0.0']],
            state: ['vasya/blog' => new ModuleStateRecord('vasya/blog', 'blog', version: '1.0.0')],
        );

        $result = $service->update('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('cannot change', (string) $result->error());
    }

    private MigrationRunnerInterface&Stub $migrator;

    /** @var list<array{0: string, 1: string|null}> */
    private array $migratorCalls = [];

    /**
     * The registry marks such a module broken and leaves the site running; installing is where it
     * is an error worth refusing, and the refusal says the same sentence the listing shows.
     */
    public function testAModuleWhoseAliasNamesSomethingTheCoreHoldsIsRefused(): void
    {
        $service = $this->service(
            ['vasya/blog' => ['alias' => 'system']],
            reserved: ['system' => 'the migrations and the translations of the CMS'],
        );

        $result = $service->install('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('is reserved', (string) $result->error());
        self::assertSame([], $this->migratorCalls);
    }

    /**
     * The record has to exist before the migrations run — a module's migrations are found through
     * it — so a migration that fails leaves a module the site has written down. What it must not
     * leave is a module the site loads: services and routes built against half a schema is the
     * "installed it and got a 500" that has no obvious way back, because installing again used to
     * answer "already installed".
     */
    public function testAnInstallationThatFailedHalfwayLeavesTheModuleUnloaded(): void
    {
        $this->migrationFailure = 'Table blog_posts already exists';
        $service = $this->service(['vasya/blog' => []]);

        $result = $service->install('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('Table blog_posts already exists', (string) $result->error());

        $record = (new ModuleStateStore($this->stateFile))->find('vasya/blog');
        self::assertNotNull($record);
        self::assertTrue($record->installing, 'The unfinished installation is written down.');

        self::assertNotNull($this->repository);
        $registry = new ModuleRegistry($this->repository, new ModuleStateStore($this->stateFile));
        self::assertArrayNotHasKey('vasya/blog', $registry->enabled(), 'Nothing of it is loaded.');
        self::assertArrayHasKey(
            'vasya/blog',
            $registry->installed(),
            'Its migrations are still a source: that is how the job gets finished.'
        );
    }

    /**
     * And the way out is to run the same command again, which the "already installed" guard used
     * to refuse.
     */
    public function testAnInstallationThatFailedCanBeRunAgain(): void
    {
        $this->migrationFailure = 'Deadlock found when trying to get lock';
        $service = $this->service(['vasya/blog' => []]);
        $service->install('vasya/blog');

        $this->migrationFailure = null;
        $result = $service->install('vasya/blog');

        self::assertTrue($result->isSuccessful());

        $record = (new ModuleStateStore($this->stateFile))->find('vasya/blog');
        self::assertNotNull($record);
        self::assertFalse($record->installing);
        self::assertTrue($record->enabled);
    }

    /**
     * Switching such a module on would be building on a schema nobody can describe. Uninstalling
     * it is deliberately still allowed — it is the way out when installing again cannot help.
     */
    public function testAModuleWhoseInstallationDidNotFinishCannotBeSwitchedOn(): void
    {
        $service = $this->service(
            ['vasya/blog' => []],
            ['vasya/blog' => new ModuleStateRecord(key: 'vasya/blog', alias: 'blog', installing: true)],
        );

        $result = $service->enable('vasya/blog');

        self::assertFalse($result->isSuccessful());
        self::assertStringContainsString('did not finish', (string) $result->error());

        self::assertTrue($service->uninstall('vasya/blog')->isSuccessful());
    }

    /**
     * @param array<string, array<string, mixed>> $modules
     * @param array<string, ModuleStateRecord>    $state
     */
    private function service(array $modules, array $state = [], array $reserved = []): ModuleInstallService
    {
        $manifests = [];
        foreach ($modules as $key => $options) {
            $manifests[$key] = new ModuleManifest(
                key: $key,
                alias: $options['alias'] ?? basename($key),
                path: $this->root . $key,
                name: ucfirst(basename($key)),
                version: $options['version'] ?? '1.0.0',
                system: $options['system'] ?? false,
                requires: $options['requires'] ?? new ModuleRequirements(),
            );
        }

        $repository = new class ($manifests) implements ModuleRepositoryInterface {
            /** @param array<string, ModuleManifest> $modules */
            public function __construct(private readonly array $modules)
            {
            }

            public function all(): array
            {
                return $this->modules;
            }

            public function find(string $key): ?ModuleManifest
            {
                return $this->modules[$key] ?? null;
            }

            public function forget(): void
            {
            }
        };

        $store = new ModuleStateStore($this->stateFile);
        if ($state !== []) {
            $store->save($state);
        }

        // Roles are not what these tests are about: the operations only ever hand permissions to
        // the two services below, and both are given a repository that holds nothing.
        $roles = $this->createStub(RoleRepositoryInterface::class);
        $roles->method('all')->willReturn(new Collection());

        $this->migrator = $this->createStub(MigrationRunnerInterface::class);
        $this->migratorCalls = [];
        $this->migrator->method('run')->willReturnCallback(function (?string $source = null): array {
            $this->migratorCalls[] = ['run', $source];

            if ($this->migrationFailure !== null) {
                throw new RuntimeException($this->migrationFailure);
            }

            return [];
        });
        $this->migrator->method('rollback')->willReturnCallback(function (?string $source = null): array {
            $this->migratorCalls[] = ['rollback', $source];

            return [];
        });
        $this->migrator->method('irreversible')->willReturnCallback(
            fn (string $source): array => array_map(
                static fn (string $name): MigrationFile => new MigrationFile($source, '20260825110000', $name, ''),
                $this->irreversibleMigrations
            )
        );

        $this->repository = $repository;

        $mutex = $this->createStub(\Johncms\Scheduler\ScheduleMutexInterface::class);
        $mutex->method('acquire')->willReturn(true);
        return new ModuleInstallService(
            new ModuleRegistry($repository, new ModuleStateStore($this->stateFile), reserved: $reserved),
            $repository,
            $store,
            $this->migrator,
            new ModuleCacheInvalidator($this->root . 'cache' . DS),
            new ModuleAssetPublisher($this->root . 'public' . DS),
            new RolePermissionPurger([], $roles, $this->root . 'backups'),
            new DefaultPermissionsApplier($roles, new DefaultPermissions(new PermissionRegistry())),
            new \Johncms\Updates\SystemUpdateLock($mutex),
            $this->createStub(\Johncms\Updates\ModuleUpdateFinisherInterface::class),
            $this->createStub(\Johncms\Updates\SystemUpdateStateInterface::class),
        );
    }
}
