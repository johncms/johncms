<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Album\Application;

use Johncms\Modules\Album\Application\UseCases\UpdateAlbumSettingsUseCase;
use Johncms\Modules\Album\Domain\Repository\AlbumSettingsRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class UpdateAlbumSettingsUseCaseTest extends TestCase
{
    public function testTheSwitchOfTheCommentsIsSaved(): void
    {
        $settings = new class implements AlbumSettingsRepositoryInterface {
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

        new UpdateAlbumSettingsUseCase($settings)->execute(false);

        self::assertFalse($settings->saved);
    }
}
