<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Modules\Admin\Application\DTO\SystemSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateSystemSettingsUseCase;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateSystemSettingsUseCaseTest extends TestCase
{
    public function testTheWelcomeIsSavedAsPlainTextIndependentlyOfSeoAndOtherSettings(): void
    {
        $repository = new FakeSystemConfigRepository(['custom_module_setting' => 'keep', 'registration_moderation' => true, 'mod_album_comm' => true]);
        $dto = new SystemSettingsDTO(
            theme: 'default',
            email: 'admin@example.com',
            timeShift: 0,
            copyright: 'Our community',
            homeUrl: 'https://example.com',
            maxFileSize: 1024,
            metaTitle: 'Community',
            metaKeywords: '',
            metaDescription: 'Search description',
            privacyPolicyUrl: '',
            termsOfUseUrl: '',
            personalDataPolicyUrl: '',
            cookiePolicyUrl: '',
            homepageWelcome: '<b>Welcome</b>',
            publicProfiles: true,
        );

        (new UpdateSystemSettingsUseCase($repository))->execute($dto);

        self::assertSame('<b>Welcome</b>', $repository->saved['homepage_welcome']);
        self::assertSame('Search description', $repository->saved['meta_desc']);
        self::assertTrue($repository->saved['public_profiles']);
        self::assertSame('keep', $repository->saved['custom_module_setting']);
        // Edited on pages of their own: this form does not send them and must not reset them.
        self::assertTrue($repository->saved['registration_moderation']);
        self::assertTrue($repository->saved['mod_album_comm']);
    }
}
