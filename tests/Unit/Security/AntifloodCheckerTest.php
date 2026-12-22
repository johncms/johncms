<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Identity;
use Johncms\Auth\AuthTables;
use Johncms\Config\ConfigRepository;
use Johncms\Security\AntifloodChecker;
use Johncms\Users\User;
use PHPUnit\Framework\TestCase;
use Tests\Support\BootsInMemoryDatabase;
use Tests\Support\RunsMigrations;
use Tests\Support\CurrentUserFactory;

final class AntifloodCheckerTest extends TestCase
{
    use BootsInMemoryDatabase;
    use RunsMigrations;

    /** When the user of the test posted. */
    private int $postedAt = 0;

    protected function setUp(): void
    {
        $this->bootDatabase();
        $this->migrate('system', 'initial_auth_schema');
        $this->createUsersTable();
    }

    protected function tearDown(): void
    {
        $this->shutdownDatabase();
    }

    public function testStaffWaitTheShortFixedDelay(): void
    {
        $this->configureAntiflood(day: 60, night: 60, mode: 3);

        $checker = new AntifloodChecker(CurrentUserFactory::withProfile($this->userWhoJustPosted()), $this->accessChecker(allows: true));

        $this->assertDelay(4, $checker);
    }

    public function testEverybodyElseWaitsWhatTheSiteConfigured(): void
    {
        $this->configureAntiflood(day: 60, night: 60, mode: 3);

        $checker = new AntifloodChecker(CurrentUserFactory::withProfile($this->userWhoJustPosted()), $this->accessChecker(allows: false));

        $this->assertDelay(60, $checker);
    }

    /**
     * The adaptive mode asks whether anybody of the staff is around. Staff is now "holds a role
     * that was granted", not "has a number above zero".
     */
    public function testTheAdaptiveModeSeesTheStaffThroughTheirRoles(): void
    {
        $this->configureAntiflood(day: 10, night: 300, mode: 1);
        $checker = new AntifloodChecker(CurrentUserFactory::withProfile($this->userWhoJustPosted()), $this->accessChecker(allows: false));

        $this->assertDelay(300, $checker, 'Nobody of the staff is online');

        $moderator = $this->createUser(lastdate: time());
        Capsule::table(AuthTables::USER_ROLES)->insert(
            ['user_id' => $moderator->id, 'role_id' => 3, 'granted_at' => time()]
        );

        $this->assertDelay(10, $checker);
    }

    public function testAGrantThatRanOutDoesNotCountAsStaffOnline(): void
    {
        $this->configureAntiflood(day: 10, night: 300, mode: 1);
        $moderator = $this->createUser(lastdate: time());
        Capsule::table(AuthTables::USER_ROLES)->insert(
            [
                'user_id'    => $moderator->id,
                'role_id'    => 3,
                'granted_at' => time() - 100,
                'expires_at' => time() - 10,
            ]
        );

        $checker = new AntifloodChecker(CurrentUserFactory::withProfile($this->userWhoJustPosted()), $this->accessChecker(allows: false));

        $this->assertDelay(300, $checker);
    }

    /**
     * The day/night mode picks the delay by the hours of the day that are set, not by the delays
     * themselves. The hours are put around the current one with an hour to spare on either side, so
     * the hour changing while the test runs changes nothing.
     */
    public function testTheDayNightModeAppliesTheDayDelayInTheHoursOfTheDay(): void
    {
        $hour = (int) date('G');
        $this->configureAntiflood(day: 60, night: 5, mode: 2, dayFrom: $hour - 1, dayTo: $hour + 2);

        $checker = new AntifloodChecker(CurrentUserFactory::withProfile($this->userWhoJustPosted()), $this->accessChecker(allows: false));

        $this->assertDelay(60, $checker);
    }

    public function testTheDayNightModeAppliesTheNightDelayOutsideTheHoursOfTheDay(): void
    {
        $hour = (int) date('G');
        $this->configureAntiflood(day: 5, night: 60, mode: 2, dayFrom: $hour + 2, dayTo: $hour + 3);

        $checker = new AntifloodChecker(CurrentUserFactory::withProfile($this->userWhoJustPosted()), $this->accessChecker(allows: false));

        $this->assertDelay(60, $checker);
    }

    /** The delay counts from the post, and the seconds the test itself took are already out of it. */
    private function assertDelay(int $expected, AntifloodChecker $checker, string $message = ''): void
    {
        $before = time();
        $delay = $checker->getRemainingSeconds() - $this->postedAt;
        $after = time();

        self::assertGreaterThanOrEqual($expected, $delay + $after, $message);
        self::assertLessThanOrEqual($expected, $delay + $before, $message);
    }

    private function configureAntiflood(int $day, int $night, int $mode, int $dayFrom = 10, int $dayTo = 22): void
    {
        ConfigRepository::init(['johncms' => ['antiflood' => [
            'day'     => $day,
            'night'   => $night,
            'mode'    => $mode,
            'dayfrom' => $dayFrom,
            'dayto'   => $dayTo,
        ]]]);
    }

    private function userWhoJustPosted(): User
    {
        $this->postedAt = time();
        $user = new User();
        $user->forceFill(['id' => 1, 'lastpost' => $this->postedAt]);

        return $user;
    }

    private function createUser(int $lastdate): User
    {
        $user = new User();
        $user->fill(['name' => 'staff-' . uniqid(), 'lastdate' => $lastdate]);
        $user->save();

        return $user;
    }

    private function accessChecker(bool $allows): AccessCheckerInterface
    {
        return new class ($allows) implements AccessCheckerInterface {
            public function __construct(private readonly bool $allows)
            {
            }

            public function allows(string $permission, mixed $subject = null): bool
            {
                return $permission === CorePermissions::ANTIFLOOD_RELAXED && $this->allows;
            }

            public function allowsFor(Identity $identity, string $permission, mixed $subject = null): bool
            {
                return $this->allows($permission, $subject);
            }
        };
    }

    private function createUsersTable(): void
    {
        Capsule::schema()->create(
            'users',
            static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->default('');
                $table->integer('lastdate')->default(0);
                $table->integer('lastpost')->default(0);
            }
        );
    }
}
