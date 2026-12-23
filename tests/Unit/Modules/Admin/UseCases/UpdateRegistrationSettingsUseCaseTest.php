<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Modules\Admin\Application\DTO\RegistrationSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateRegistrationSettingsUseCase;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateRegistrationSettingsUseCaseTest extends TestCase
{
    public function testOnlyTheSettingsOfRegistrationChange(): void
    {
        $repository = new FakeSystemConfigRepository(['copyright' => 'Our site', 'user_email_required' => 1, 'registration_moderation' => null]);

        (new UpdateRegistrationSettingsUseCase($repository))->execute(
            new RegistrationSettingsDTO(emailRequired: false, emailConfirmation: true, moderation: true)
        );

        self::assertSame(
            ['copyright' => 'Our site', 'user_email_required' => 0, 'registration_moderation' => true, 'user_email_confirmation' => 1],
            $repository->saved
        );
    }
}
