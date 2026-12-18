<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Johncms\Auth\Events\AuthEventType;
use Johncms\Auth\External\ExternalIdentityProviderInterface;
use Johncms\Auth\External\ExternalIdentityProviderRegistry;
use Johncms\Auth\Infrastructure\Persistence\Repository\EloquentAuthEventRepository;
use Johncms\Auth\AuthTables;
use Johncms\Modules\Admin\Application\UseCases\GetAuthLogUseCase;
use Johncms\Modules\Admin\Domain\Enums\AuthLogPeriod;
use Johncms\Modules\Admin\Domain\ValueObjects\AuthLogFilter;
use Johncms\Modules\Admin\Infrastructure\Persistence\Repository\EloquentAuthLogRepository;
use Johncms\Users\User;
use PHPUnit\Framework\TestCase;
use Tests\Support\BootsInMemoryDatabase;
use Tests\Support\RunsMigrations;

final class GetAuthLogUseCaseTest extends TestCase
{
    use BootsInMemoryDatabase;
    use RunsMigrations;

    private EloquentAuthEventRepository $events;

    private GetAuthLogUseCase $useCase;

    protected function setUp(): void
    {
        $this->bootDatabase();
        // The event labels are named through the gettext helpers, which nothing has registered in
        // an isolated unit test.
        TranslatorFunctions::register(new Translator());
        $this->migrate('system', 'initial_auth_schema');
        $this->createUsersTable();

        $this->events = new EloquentAuthEventRepository();
        $github = self::createStub(ExternalIdentityProviderInterface::class);
        $github->method('key')->willReturn('github');
        $github->method('label')->willReturn('GitHub');
        $this->useCase = new GetAuthLogUseCase(new EloquentAuthLogRepository(), new ExternalIdentityProviderRegistry([$github]));
    }

    protected function tearDown(): void
    {
        $this->shutdownDatabase();
    }

    public function testTheNewestEntryComesFirst(): void
    {
        $this->store(AuthEventType::LoginSuccess->value, 7, createdAt: 100);
        $this->store(AuthEventType::Logout->value, 7, createdAt: 200);

        $rows = $this->useCase->getPage(new AuthLogFilter(), 10, 0);

        self::assertSame(['logout', 'login.success'], array_column($rows, 'event'));
    }

    /**
     * A sign-in through a service reads as the service the visitor saw, and one whose module is
     * gone still reads as its key.
     */
    public function testTheServiceOfASignInIsNamed(): void
    {
        $this->store(AuthEventType::ExternalLogin->value, 7, context: ['provider' => 'github'], createdAt: 200);
        $this->store(AuthEventType::ExternalLogin->value, 7, context: ['provider' => 'telegram'], createdAt: 100);

        $rows = $this->useCase->getPage(new AuthLogFilter(), 10, 0);

        self::assertSame('Signed in through a service', $rows[0]->label);
        self::assertSame(['Service: GitHub'], $rows[0]->details);
        self::assertSame(['Service: telegram'], $rows[1]->details);
    }

    public function testTheNamesBehindTheIdsAreFilledIn(): void
    {
        $user = $this->createUser('Tester');
        $admin = $this->createUser('Root');
        $this->store(AuthEventType::RoleGranted->value, $user->id, $admin->id);

        $row = $this->useCase->getPage(new AuthLogFilter(), 10, 0)[0];

        self::assertSame('Tester', $row->userName);
        self::assertSame('Root', $row->actorName);
    }

    /**
     * "Everything about this user" has to include what they did to somebody else, or the filter
     * would hide exactly the entries an investigation is after.
     */
    public function testFilteringByUserFindsThemAsTheActorToo(): void
    {
        $this->store(AuthEventType::LoginSuccess->value, 7);
        $this->store(AuthEventType::RoleGranted->value, 9, 7);
        $this->store(AuthEventType::LoginSuccess->value, 8);

        self::assertSame(2, $this->useCase->count(new AuthLogFilter(userId: 7)));
        self::assertCount(2, $this->useCase->getPage(new AuthLogFilter(userId: 7), 10, 0));
    }

    public function testFilteringByEventNarrowsTheList(): void
    {
        $this->store(AuthEventType::LoginSuccess->value, 7);
        $this->store(AuthEventType::LoginFailed->value, 7);

        self::assertSame(1, $this->useCase->count(new AuthLogFilter(event: AuthEventType::LoginFailed->value)));
    }

    public function testTheSearchFindsTheEntriesAboutAnAccountByPartOfItsNickname(): void
    {
        $user = $this->createUser('Gandalf');
        $other = $this->createUser('Saruman');
        $this->store(AuthEventType::LoginSuccess->value, $user->id);
        $this->store(AuthEventType::RoleGranted->value, $other->id, $user->id);
        $this->store(AuthEventType::LoginSuccess->value, $other->id);

        self::assertSame(2, $this->useCase->count(new AuthLogFilter(search: 'anda')));
    }

    public function testTheSearchFindsAnAccountByItsNumber(): void
    {
        $this->store(AuthEventType::LoginSuccess->value, 7);
        $this->store(AuthEventType::LoginSuccess->value, 77);

        self::assertSame(1, $this->useCase->count(new AuthLogFilter(search: '7')));
    }

    /**
     * A sign-in refused for a login that does not exist names no account: the address is the only
     * thread that ties the attempts together.
     */
    public function testTheSearchFindsTheEntriesFromAnAddress(): void
    {
        $this->store(AuthEventType::LoginFailed->value, null, ip: '198.51.100.7');
        $this->store(AuthEventType::LoginFailed->value, null, ip: '198.51.100.8');

        self::assertSame(1, $this->useCase->count(new AuthLogFilter(search: '198.51.100.7')));
    }

    public function testThePeriodLeavesOutTheOlderEntries(): void
    {
        $now = 10_000_000;
        $this->store(AuthEventType::LoginSuccess->value, 7, createdAt: $now - 3600);
        $this->store(AuthEventType::LoginSuccess->value, 7, createdAt: $now - 2 * 86400);

        self::assertSame(1, $this->useCase->count(new AuthLogFilter(period: AuthLogPeriod::DAY), $now));
        self::assertSame(2, $this->useCase->count(new AuthLogFilter(period: AuthLogPeriod::WEEK), $now));
    }

    public function testTheNameOfTheAccountTheLogIsNarrowedTo(): void
    {
        $user = $this->createUser('Tester');

        self::assertSame('Tester', $this->useCase->userName($user->id));
        self::assertNull($this->useCase->userName(999));
    }

    /**
     * A module may log events of its own, and a module that has since been removed leaves rows
     * with a key nothing knows. The screen must show them rather than fail on them.
     */
    public function testAnUnknownEventIsShownUnderItsOwnKey(): void
    {
        $this->store('shop.order.paid', 7);

        $row = $this->useCase->getPage(new AuthLogFilter(), 10, 0)[0];

        self::assertSame('shop.order.paid', $row->label);
    }

    public function testTheContextIsFlattenedIntoLines(): void
    {
        $this->store(AuthEventType::LoginFailed->value, null, context: ['reason' => 'invalid_credentials']);

        self::assertSame(['reason: invalid_credentials'], $this->useCase->getPage(new AuthLogFilter(), 10, 0)[0]->details);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function store(
        string $event,
        ?int $userId = null,
        ?int $actorId = null,
        array $context = [],
        int $createdAt = 1000,
        string $ip = '192.0.2.10',
    ): void {
        $this->events->store(
            [
                'user_id'    => $userId,
                'actor_id'   => $actorId,
                'event'      => $event,
                'ip'         => $ip,
                'user_agent' => 'Mozilla/5.0',
                'context'    => $context === [] ? null : $context,
                'created_at' => $createdAt,
            ]
        );
    }

    private function createUser(string $name): User
    {
        $user = new User();
        $user->fill(['name' => $name]);
        $user->save();

        return $user;
    }

    private function createUsersTable(): void
    {
        Capsule::schema()->create(
            'users',
            static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->default('');
            }
        );
    }
}
