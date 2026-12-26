<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Online\UseCases;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authentication\AuthenticatorChain;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\RoleLevels;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\Authorization\PermissionResolver;
use Johncms\Auth\Authorization\UserOriginVisibility;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Online\Application\DTO\OnlineItemDTO;
use Johncms\Modules\Online\Application\UseCases\GetOnlineUsersUseCase;
use Johncms\Modules\Online\Domain\Repository\OnlineUserRepositoryInterface;
use Johncms\Users\UserPlaceFormatterInterface;
use Johncms\Users\User;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Tests\Support\FakeProfileLinks;
use Tests\Support\FakeRoleRepository;
use Tests\Support\FakeUserRepository;
use Twig\Markup;

final class GetOnlineUsersUseCaseTest extends TestCase
{
    private OnlineUserRepositoryInterface&Stub $repository;
    private UserPlaceFormatterInterface&Stub $placeFormatter;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(OnlineUserRepositoryInterface::class);
        $this->placeFormatter = $this->createStub(UserPlaceFormatterInterface::class);
        // The time on the site is written out through the gettext helpers, which nothing has
        // registered in an isolated unit test.
        TranslatorFunctions::register(new Translator());
    }

    public function testCountDelegatesToRepository(): void
    {
        $repository = $this->createMock(OnlineUserRepositoryInterface::class);
        $repository->expects(self::once())->method('countOnline')->willReturn(7);
        $this->repository = $repository;

        self::assertSame(7, $this->makeUseCase()->count());
    }

    public function testGetPagePassesSlicingToRepository(): void
    {
        $repository = $this->createMock(OnlineUserRepositoryInterface::class);
        $repository
            ->expects(self::once())
            ->method('getOnline')
            ->with(10, 20)
            ->willReturn(new Collection());
        $this->repository = $repository;

        self::assertCount(0, $this->makeUseCase()->getPage(10, 20));
    }

    public function testGetPageMapsUserToDtoWithoutFormatter(): void
    {
        $user = new User(['id' => 42, 'name' => 'Bob', 'place' => '/some/place', 'movings' => 5, 'sestime' => 100, 'browser' => 'UA']);

        $this->repository->method('getOnline')->willReturn(new Collection([$user]));
        $this->placeFormatter->method('format')
            ->willReturnCallback(static fn (?string $place): Markup => new Markup((string) $place, 'UTF-8'));

        $result = $this->makeUseCase()->getPage(10, 0);

        self::assertInstanceOf(OnlineItemDTO::class, $result[0]);
        self::assertSame(42, $result[0]->id);
        self::assertSame('Bob', $result[0]->name);
        self::assertSame('/profile/42', $result[0]->profileUrl);
        self::assertSame('/some/place', (string) $result[0]->placeName);
        self::assertSame(5, $result[0]->pageChanges);
        self::assertNotSame('', $result[0]->sessionDuration);
    }

    private function makeUseCase(): GetOnlineUsersUseCase
    {
        $roles = new FakeRoleRepository();
        $visibility = new UserOriginVisibility(
            $this->createStub(AccessCheckerInterface::class),
            new CurrentUser(new AuthenticatorChain([]), new PermissionResolver($roles), new RequestStack(), new FakeUserRepository()),
            new RoleLevels($roles),
        );

        return new GetOnlineUsersUseCase($this->repository, $this->placeFormatter, new FakeProfileLinks(), $visibility, new StaffTitles($roles));
    }
}
