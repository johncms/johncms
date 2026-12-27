<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Modules\Admin\Application\DTO\SitemapSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateSitemapSettingsUseCase;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateSitemapSettingsUseCaseTest extends TestCase
{
    public function testTheListsReplaceTheFormerOnesAndTheOtherSettingsStay(): void
    {
        $repository = new FakeSystemConfigRepository([
            'lng'     => 'ru',
            'sitemap' => ['excluded' => ['/a/', '/b/'], 'additional' => ['/c/']],
        ]);

        (new UpdateSitemapSettingsUseCase($repository))->execute(
            SitemapSettingsDTO::fromText(" /online/ \r\n\r\n/forum/*\r\n/online/", "\n"),
        );

        self::assertSame('ru', $repository->saved['lng']);
        self::assertSame(['excluded' => ['/online/', '/forum/*'], 'additional' => []], $repository->saved['sitemap']);
    }
}
