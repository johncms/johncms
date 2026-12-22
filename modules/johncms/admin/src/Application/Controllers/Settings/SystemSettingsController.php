<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Settings;

use Johncms\Auth\RegistrationSettings;
use Johncms\Http\Session;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\UploadLimits;
use Johncms\Modules\Admin\Application\DTO\SystemSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateSiteLogoUseCase;
use Johncms\Modules\Admin\Application\UseCases\UpdateSystemSettingsUseCase;
use Johncms\Modules\Admin\Domain\Enums\SiteLogoProblem;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Exceptions\SiteLogoException;
use Johncms\Modules\Admin\Domain\Services\ThemeListProviderInterface;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class SystemSettingsController
{
    private const URL = '/admin/settings';

    /** The time zones of the world run from UTC−12 to UTC+14. */
    private const int SHIFT_MIN = -12;
    private const int SHIFT_MAX = 14;

    public function __construct(
        private NavChain $navChain,
        private UpdateSystemSettingsUseCase $updateSystemSettingsUseCase,
        private ThemeListProviderInterface $themeListProvider,
        private RegistrationSettings $registrationSettings,
        private Session $session,
        private UploadLimits $uploadLimits,
        private UpdateSiteLogoUseCase $updateSiteLogoUseCase,
        private UploadedFileMapper $uploadedFileMapper,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->renderForm();
    }

    public function save(Request $request): ViewResponse
    {
        try {
            $this->updateSystemSettingsUseCase->execute($this->buildDto($request));
            $this->saveLogo($request);
        } catch (ConfigWriteException) {
            return $this->renderForm(__('ERROR: Can not write file `system.local.php`'));
        } catch (SiteLogoException $exception) {
            // The rest of the form is already saved, so the page is opened anew to show it.
            $this->session->flash('error_message', $this->logoError($exception->problem));
            redirect(self::URL);
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    /**
     * @throws ConfigWriteException
     * @throws SiteLogoException
     */
    private function saveLogo(Request $request): void
    {
        if ($request->bodyInt('remove_logo')) {
            $this->updateSiteLogoUseCase->remove();

            return;
        }

        $upload = $request->files->get('logo');
        if ($upload instanceof UploadedFile && $upload->getError() !== UPLOAD_ERR_NO_FILE) {
            $this->updateSiteLogoUseCase->upload($this->uploadedFileMapper->fromUploadedFile($upload));
        }
    }

    private function logoError(SiteLogoProblem $problem): string
    {
        return match ($problem) {
            SiteLogoProblem::NotUploaded  => __('The settings are saved, but the logo did not arrive. Choose the file again.'),
            SiteLogoProblem::TooLarge     => sprintf(__('The settings are saved, but the logo is larger than %d MB.'), UpdateSiteLogoUseCase::MAX_BYTES / 1024 / 1024),
            SiteLogoProblem::NotAPicture  => __('The settings are saved, but the logo must be a PNG, JPEG, WebP or GIF picture.'),
            SiteLogoProblem::NotProcessed => __('The settings are saved, but the picture of the logo could not be processed.'),
        };
    }

    private function buildDto(Request $request): SystemSettingsDTO
    {
        $currentHost = 'https://' . $request->server->getString('HTTP_HOST', '');

        return new SystemSettingsDTO(
            theme: $request->body('skindef', 'default'),
            email: $request->body('madm', 'example@example.com'),
            timeShift: max(self::SHIFT_MIN, min(self::SHIFT_MAX, $request->bodyInt('timeshift'))),
            copyright: $request->body('copyright', 'JohnCMS'),
            homepageWelcome: trim($request->body('homepage_welcome', '')),
            homeUrl: $request->body('homeurl', $currentHost),
            maxFileSize: $request->bodyInt('flsz'),
            metaTitle: $request->body('meta_title', 'johncms'),
            metaKeywords: $request->body('meta_key', 'johncms'),
            metaDescription: $request->body('meta_desc', 'johncms'),
            userEmailRequired: $request->bodyInt('user_email_required'),
            userEmailConfirmation: $request->bodyInt('user_email_confirmation'),
            privacyPolicyUrl: trim($request->body('privacy_policy_url', '')),
            termsOfUseUrl: trim($request->body('terms_of_use_url', '')),
            personalDataPolicyUrl: trim($request->body('personal_data_policy_url', '')),
            cookiePolicyUrl: trim($request->body('cookie_policy_url', '')),
            albumComments: (bool) $request->bodyInt('mod_album_comm'),
            registrationModeration: (bool) $request->bodyInt('registration_moderation'),
            publicProfiles: (bool) $request->bodyInt('public_profiles'),
        );
    }

    private function renderForm(string $errorMessage = ''): ViewResponse
    {
        $title = __('System Settings');
        $this->navChain->add(__('Settings'));

        $timeShift = (int) config('johncms.timeshift', 0);

        return new ViewResponse(
            '@admin/settings.twig',
            [
                'title'           => $title,
                'page_title'      => __('Settings'),
                'sys_menu'        => ['settings' => true],
                'settings'        => $this->settings($timeShift),
                'themes'          => $this->themeListProvider->getAvailable(),
                'time_shifts'     => $this->timeShifts(),
                'upload_limit'    => $this->uploadLimits->maxUploadBytes(),
                'logo_max_bytes'  => UpdateSiteLogoUseCase::MAX_BYTES,
                'form_action'     => self::URL,
                'error_message'   => $errorMessage !== '' ? $errorMessage : (string) $this->session->getFlash('error_message'),
                'success_message' => (string) $this->session->getFlash('success_message'),
            ]
        );
    }

    /**
     * The shifts a site may take, each with the time it gives now, so the administrator picks the
     * time rather than works out the number.
     *
     * @return list<array{value: int, label: string}>
     */
    private function timeShifts(): array
    {
        $now = time();
        $shifts = [];
        for ($shift = self::SHIFT_MIN; $shift <= self::SHIFT_MAX; $shift++) {
            $shifts[] = [
                'value' => $shift,
                'label' => sprintf('UTC%s%d · %s', $shift < 0 ? '−' : '+', abs($shift), gmdate('H:i', $now + $shift * 3600)),
            ];
        }

        return $shifts;
    }

    /**
     * The form reads a fixed set of values, so it gets that set and not the configuration of the
     * whole site.
     *
     * @return array<string, mixed>
     */
    private function settings(int $timeShift): array
    {
        return [
            'homeurl'                 => (string) config('johncms.homeurl', ''),
            'copyright'               => (string) config('johncms.copyright', ''),
            'homepage_welcome'        => (string) config('johncms.homepage_welcome', ''),
            'email'                   => (string) config('johncms.email', ''),
            'flsz'                    => (int) config('johncms.flsz', 0),
            'user_email_required'     => (bool) config('johncms.user_email_required', false),
            'user_email_confirmation' => (bool) config('johncms.user_email_confirmation', false),
            'timeshift'               => $timeShift,
            'meta_title'              => (string) config('johncms.meta_title', ''),
            'meta_key'                => (string) config('johncms.meta_key', ''),
            'meta_desc'               => (string) config('johncms.meta_desc', ''),
            'privacy_policy_url'      => (string) config('johncms.privacy_policy_url', ''),
            'terms_of_use_url'        => (string) config('johncms.terms_of_use_url', ''),
            'personal_data_policy_url' => (string) config('johncms.personal_data_policy_url', ''),
            'cookie_policy_url'       => (string) config('johncms.cookie_policy_url', ''),
            'skindef'                 => (string) config('johncms.skindef', 'default'),
            'mod_album_comm'          => (bool) config('johncms.mod_album_comm', false),
            'registration_moderation' => $this->registrationSettings->moderationEnabled(),
            'public_profiles'         => (bool) config('johncms.public_profiles', false),
            'site_logo_url'           => (string) config('johncms.site_logo_url', ''),
        ];
    }
}
