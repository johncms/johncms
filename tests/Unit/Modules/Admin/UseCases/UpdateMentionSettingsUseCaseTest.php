<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Modules\Admin\Application\DTO\MentionSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateMentionSettingsUseCase;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateMentionSettingsUseCaseTest extends TestCase
{
    public function testTheLimitsAreSavedBesideTheOtherSettingsAndKeptInTheirRange(): void
    {
        $repository = new FakeSystemConfigRepository(['lng' => 'ru']);

        (new UpdateMentionSettingsUseCase($repository))->execute(
            new MentionSettingsDTO(maxPerText: 3, perHour: 5000, minAccountAgeHours: -4),
        );

        self::assertSame('ru', $repository->saved['lng']);
        self::assertSame(
            [
                'max_per_text'          => 3,
                'per_hour'              => UpdateMentionSettingsUseCase::MAX_PER_HOUR,
                'min_account_age_hours' => 0,
            ],
            $repository->saved['mentions'],
        );
    }
}
