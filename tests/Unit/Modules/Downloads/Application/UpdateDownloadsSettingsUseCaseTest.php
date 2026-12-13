<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Downloads\Application;

use Johncms\Modules\Downloads\Application\UseCases\UpdateDownloadsSettingsUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class UpdateDownloadsSettingsUseCaseTest extends TestCase
{
    public function testTheSwitchOfTheCommentsIsSaved(): void
    {
        $settings = new class implements DownloadsSettingsRepositoryInterface {
            public ?bool $saved = null;

            public function commentsEnabled(): bool
            {
                return true;
            }

            public function saveCommentsEnabled(bool $enabled): void
            {
                $this->saved = $enabled;
            }
        };

        new UpdateDownloadsSettingsUseCase($settings)->execute(false);

        self::assertFalse($settings->saved);
    }
}
