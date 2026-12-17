<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Authorization;

use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\DefaultPermissions;
use Johncms\Auth\Authorization\DefaultPermissionsApplier;
use Johncms\Auth\Authorization\PermissionRegistry;
use Johncms\Auth\Authorization\RoleSeeder;
use Johncms\Auth\Authorization\SystemRole;
use Johncms\Auth\Infrastructure\Persistence\Repository\EloquentRoleRepository;
use Johncms\Auth\AuthTables;
use PHPUnit\Framework\TestCase;
use Tests\Support\BootsInMemoryDatabase;
use Tests\Support\RunsMigrations;

final class DefaultPermissionsApplierTest extends TestCase
{
    use BootsInMemoryDatabase;
    use RunsMigrations;

    private EloquentRoleRepository $roles;

    private DefaultPermissionsApplier $applier;

    protected function setUp(): void
    {
        $this->bootDatabase();
        // The built-in roles are named through the gettext helpers, which nothing has registered
        // in an isolated unit test.
        TranslatorFunctions::register(new Translator());
        $this->migrate('system', 'initial_auth_schema', 'create_role_default_grants_table');

        $this->roles = new EloquentRoleRepository();
        $this->applier = new DefaultPermissionsApplier($this->roles, $this->defaults());
    }

    protected function tearDown(): void
    {
        $this->shutdownDatabase();
    }

    /**
     * The case this exists for: roles created before the code started asking about permissions,
     * carrying none of them.
     */
    public function testARoleWithoutPermissionsGetsTheDefaults(): void
    {
        $admin = $this->roles->create(SystemRole::Admin->value, 'Admin', 70, time());

        $granted = $this->applier->apply();

        self::assertEqualsCanonicalizing(
            $this->defaults()->forRole(SystemRole::Admin->value),
            $this->roles->permissionsFor([$admin->id])
        );
        self::assertArrayHasKey(SystemRole::Admin->value, $granted);
    }

    /**
     * Additive and nothing else: what a site granted on top of the defaults is not a mistake to
     * be corrected.
     */
    public function testWhatTheSiteGrantedItselfSurvives(): void
    {
        $moderator = $this->roles->create(SystemRole::ForumModerator->value, 'Moderator', 50, time());
        $this->roles->setPermissions($moderator->id, ['forum.topic.delete']);

        $this->applier->apply();

        self::assertContains('forum.topic.delete', $this->roles->permissionsFor([$moderator->id]));
        self::assertContains(CorePermissions::ANTIFLOOD_RELAXED, $this->roles->permissionsFor([$moderator->id]));
    }

    /**
     * What this table is for: a default the site took away is not handed back by the next update.
     */
    public function testARevokedDefaultStaysRevoked(): void
    {
        (new RoleSeeder($this->roles, $this->defaults()))->seed();
        $admin = $this->roles->findBySlug(SystemRole::Admin->value);
        self::assertNotNull($admin);
        $defaults = $this->defaults()->forRole(SystemRole::Admin->value);
        $this->roles->setPermissions($admin->id, array_slice($defaults, 1));

        self::assertSame([], $this->applier->apply());
        self::assertNotContains($defaults[0], $this->roles->permissionsFor([$admin->id]));
    }

    /**
     * A default the role was never given, such as one an update brought, is granted.
     */
    public function testADefaultNeverGivenIsGranted(): void
    {
        (new RoleSeeder($this->roles, $this->defaults()))->seed();
        $admin = $this->roles->findBySlug(SystemRole::Admin->value);
        self::assertNotNull($admin);
        $defaults = $this->defaults()->forRole(SystemRole::Admin->value);
        $this->roles->setPermissions($admin->id, array_slice($defaults, 1));
        $this->roles->forgetGrantedDefaults([$defaults[0]]);

        self::assertSame([SystemRole::Admin->value => [$defaults[0]]], $this->applier->apply());
        self::assertContains($defaults[0], $this->roles->permissionsFor([$admin->id]));
    }

    public function testRunningAgainGrantsNothing(): void
    {
        (new RoleSeeder($this->roles, $this->defaults()))->seed();

        self::assertSame([], $this->applier->apply());
    }

    /**
     * The defaults say nothing about a role the site added, so neither does this.
     */
    public function testARoleTheSiteAddedIsLeftAlone(): void
    {
        (new RoleSeeder($this->roles, $this->defaults()))->seed();
        $custom = $this->roles->create('news-editor', 'News editor', 20, time());

        $this->applier->apply();

        self::assertSame([], $this->roles->permissionsFor([$custom->id]));
    }

    /**
     * The matrix as the running site assembles it: from the permissions the core and the modules
     * declare, not from a copy kept in the test.
     */
    private function defaults(): DefaultPermissions
    {
        return new DefaultPermissions(new PermissionRegistry([new CorePermissions(), new ForumPermissions()]));
    }
}
