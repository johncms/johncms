<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Online\UseCases;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authentication\AuthenticatorChain;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\RoleLevels;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\Authorization\PermissionResolver;
use Johncms\Auth\Authorization\UserOriginVisibility;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Online\Application\DTO\OnlineItemDTO;
use Johncms\Modules\Online\Application\UseCases\GetUsersHistoryUseCase;
use Johncms\Modules\Online\Domain\Repository\OnlineUserRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;
use Johncms\Users\UserPlaceFormatterInterface;
use Johncms\Users\User;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Tests\Support\FakeProfileLinks;
use Tests\Support\FakeRoleRepository;
use Tests\Support\FakeUserRepository;
use Twig\Markup;

final class GetUsersHistoryUseCaseTest extends TestCase
{
    private OnlineUserRepositoryInterface&Stub $repository;
    private DateFormatterInterface&Stub $dateFormatter;
    private UserPlaceFormatterInterface&Stub $placeFormatter;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(OnlineUserRepositoryInterface::class);
        $this->dateFormatter = $this->createStub(DateFormatterInterface::class);
        $this->placeFormatter = $this->createStub(UserPlaceFormatterInterface::class);
    }

    public function testCountDelegatesToHistory(): void
    {
        $repository = $this->createMock(OnlineUserRepositoryInterface::class);
        $repository->expects(self::once())->method('countHistory')->willReturn(3);
        $this->repository = $repository;

        self::assertSame(3, $this->makeUseCase()->count());
    }

    public function testGetPagePassesSlicingToHistory(): void
    {
        $repository = $this->createMock(OnlineUserRepositoryInterface::class);
        $repository
            ->expects(self::once())
            ->method('getHistory')
            ->with(10, 20)
            ->willReturn(new Collection());
        $this->repository = $repository;

        self::assertCount(0, $this->makeUseCase()->getPage(10, 20));
    }

    public function testGetPageUsesDisplayDateForHistory(): void
    {
        $user = new User(['id' => 7, 'name' => 'Bob', 'place' => '/some/place', 'sestime' => 100, 'lastdate' => 200, 'browser' => 'UA']);

        $this->repository->method('getHistory')->willReturn(new Collection([$user]));
        $this->placeFormatter->method('format')
            ->willReturnCallback(static fn (?string $place): Markup => new Markup((string) $place, 'UTF-8'));
        $dateFormatter = $this->createMock(DateFormatterInterface::class);
        $dateFormatter->expects(self::once())->method('format')->with(200)->willReturn('DD');
        $this->dateFormatter = $dateFormatter;

        $result = $this->makeUseCase()->getPage(10, 0);

        self::assertInstanceOf(OnlineItemDTO::class, $result[0]);
        self::assertSame('/some/place', (string) $result[0]->placeName);
        self::assertSame('DD', $result[0]->lastVisit);
    }

    private function makeUseCase(): GetUsersHistoryUseCase
    {
        $roles = new FakeRoleRepository();
        $visibility = new UserOriginVisibility(
            $this->createStub(AccessCheckerInterface::class),
            new CurrentUser(new AuthenticatorChain([]), new PermissionResolver($roles), new RequestStack(), new FakeUserRepository()),
            new RoleLevels($roles),
        );

        return new GetUsersHistoryUseCase($this->repository, $this->dateFormatter, $this->placeFormatter, new FakeProfileLinks(), $visibility, new StaffTitles($roles));
    }
}
