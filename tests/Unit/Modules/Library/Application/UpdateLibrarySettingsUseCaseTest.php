<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Library\Application;

use Johncms\Modules\Library\Application\UseCases\UpdateLibrarySettingsUseCase;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class UpdateLibrarySettingsUseCaseTest extends TestCase
{
    public function testTheSwitchOfTheCommentsIsSaved(): void
    {
        $settings = new class implements LibrarySettingsRepositoryInterface {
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

        new UpdateLibrarySettingsUseCase($settings)->execute(false);

        self::assertFalse($settings->saved);
    }
}
