<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Online\UseCases;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Online\Application\DTO\OnlineItemDTO;
use Johncms\Modules\Online\Application\UseCases\GetOnlineGuestsUseCase;
use Johncms\Modules\Online\Domain\Repository\OnlineGuestRepositoryInterface;
use Johncms\Users\UserPlaceFormatterInterface;
use Johncms\Users\GuestSession;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Twig\Markup;

final class GetOnlineGuestsUseCaseTest extends TestCase
{
    private OnlineGuestRepositoryInterface&Stub $repository;
    private UserPlaceFormatterInterface&Stub $placeFormatter;

    protected function setUp(): void
    {
        // __('Guest') нуждается в зарегистрированном переводчике (возвращает оригиналы)
        TranslatorFunctions::register(new Translator());
        $this->repository = $this->createStub(OnlineGuestRepositoryInterface::class);
        $this->placeFormatter = $this->createStub(UserPlaceFormatterInterface::class);
    }

    public function testCountDelegatesToRepository(): void
    {
        $repository = $this->createMock(OnlineGuestRepositoryInterface::class);
        $repository->expects(self::once())->method('countOnline')->willReturn(4);
        $this->repository = $repository;

        self::assertSame(4, $this->makeUseCase()->count());
    }

    public function testGetPageAnonymizesAndEnrichesGuests(): void
    {
        $guest = new GuestSession([
            'place'        => '/some/place',
            'movings'      => 2,
            'sestime'      => 50,
            'browser'      => 'UA',
            'ip'           => '1.2.3.4',
            'ip_via_proxy' => '0.0.0.0',
        ]);

        $this->repository->method('getOnline')->willReturn(new Collection([$guest]));
        $this->placeFormatter->method('format')
            ->willReturnCallback(static fn (?string $place): Markup => new Markup((string) $place, 'UTF-8'));

        $result = $this->makeUseCase()->getPage(10, 0);

        self::assertInstanceOf(OnlineItemDTO::class, $result[0]);
        self::assertSame(0, $result[0]->id);
        self::assertSame('Guest', $result[0]->name);
        self::assertSame('', $result[0]->profileUrl);
        self::assertSame('/some/place', (string) $result[0]->placeName);
        self::assertSame(2, $result[0]->pageChanges);
        self::assertNotSame('', $result[0]->sessionDuration);
    }

    private function makeUseCase(): GetOnlineGuestsUseCase
    {
        return new GetOnlineGuestsUseCase($this->repository, $this->placeFormatter);
    }
}
