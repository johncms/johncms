<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Settings;

use Johncms\Http\Session;
use Johncms\Http\UploadedFileDTO;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\UploadLimits;
use Johncms\Modules\Admin\Application\DTO\SystemSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateSiteIconUseCase;
use Johncms\Modules\Admin\Application\UseCases\UpdateSiteLogoUseCase;
use Johncms\Modules\Admin\Application\UseCases\UpdateSitePreviewUseCase;
use Johncms\Modules\Admin\Application\UseCases\UpdateSystemSettingsUseCase;
use Johncms\Modules\Admin\Domain\Enums\SiteIconProblem;
use Johncms\Modules\Admin\Domain\Enums\SiteLogoProblem;
use Johncms\Modules\Admin\Domain\Enums\SitePreviewProblem;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Exceptions\SiteIconException;
use Johncms\Modules\Admin\Domain\Exceptions\SiteLogoException;
use Johncms\Modules\Admin\Domain\Exceptions\SitePreviewException;
use Johncms\Modules\Admin\Domain\Services\ThemeListProviderInterface;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\View\SiteIcon\SiteIconFile;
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
        private Session $session,
        private UploadLimits $uploadLimits,
        private UpdateSiteLogoUseCase $updateSiteLogoUseCase,
        private UpdateSiteIconUseCase $updateSiteIconUseCase,
        private UpdateSitePreviewUseCase $updateSitePreviewUseCase,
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
            // One refused picture does not stop the others.
            $errors = array_filter([$this->saveLogo($request), $this->saveIcon($request), $this->savePreview($request)]);
        } catch (ConfigWriteException) {
            return $this->renderForm(__('ERROR: Can not write file `system.local.php`'));
        }

        if ($errors !== []) {
            // The rest of the form is already saved, so the page is opened anew to show it.
            $this->session->flash('error_message', implode(' ', $errors));
            redirect(self::URL);
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    /**
     * @return string|null Why the picture was refused; null when there is nothing to say.
     * @throws ConfigWriteException
     */
    private function saveLogo(Request $request): ?string
    {
        try {
            if ($request->bodyInt('remove_logo')) {
                $this->updateSiteLogoUseCase->remove();
            } elseif (($upload = $this->uploaded($request, 'logo')) !== null) {
                $this->updateSiteLogoUseCase->upload($upload);
            }
        } catch (SiteLogoException $exception) {
            return $this->logoError($exception->problem);
        }

        return null;
    }

    /**
     * @return string|null Why the picture was refused; null when there is nothing to say.
     * @throws ConfigWriteException
     */
    private function saveIcon(Request $request): ?string
    {
        if ($request->bodyInt('remove_icon')) {
            $this->updateSiteIconUseCase->remove();

            return null;
        }

        $removeSvg = (bool) $request->bodyInt('remove_icon_svg');
        if ($removeSvg) {
            $this->updateSiteIconUseCase->removeSvg();
        }

        try {
            $this->updateSiteIconUseCase->upload(
                picture: $this->uploaded($request, 'icon'),
                svg: $removeSvg ? null : $this->uploaded($request, 'icon_svg'),
            );
        } catch (SiteIconException $exception) {
            return $this->iconError($exception->problem);
        }

        return null;
    }

    /**
     * @return string|null Why the picture was refused; null when there is nothing to say.
     * @throws ConfigWriteException
     */
    private function savePreview(Request $request): ?string
    {
        try {
            if ($request->bodyInt('remove_preview')) {
                $this->updateSitePreviewUseCase->remove();
            } elseif (($upload = $this->uploaded($request, 'preview')) !== null) {
                $this->updateSitePreviewUseCase->upload($upload);
            }
        } catch (SitePreviewException $exception) {
            return $this->previewError($exception->problem);
        }

        return null;
    }

    /** The file of the field, or null when none was chosen. */
    private function uploaded(Request $request, string $field): ?UploadedFileDTO
    {
        $upload = $request->files->get($field);

        return $upload instanceof UploadedFile && $upload->getError() !== UPLOAD_ERR_NO_FILE
            ? $this->uploadedFileMapper->fromUploadedFile($upload)
            : null;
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

    private function iconError(SiteIconProblem $problem): string
    {
        return match ($problem) {
            SiteIconProblem::NotUploaded       => __('The settings are saved, but the icon did not arrive. Choose the file again.'),
            SiteIconProblem::TooLarge          => sprintf(__('The settings are saved, but the icon is larger than %d MB.'), UpdateSiteIconUseCase::MAX_BYTES / 1024 / 1024),
            SiteIconProblem::NotAPicture       => __('The settings are saved, but the icon must be a PNG, JPEG or WebP picture.'),
            SiteIconProblem::TooSmall          => sprintf(__('The settings are saved, but the icon is smaller than %1$d×%1$d pixels.'), UpdateSiteIconUseCase::MIN_SIDE),
            SiteIconProblem::NotProcessed      => __('The settings are saved, but the picture of the icon could not be processed.'),
            SiteIconProblem::NotSvg            => __('The settings are saved, but the SVG file of the icon holds no drawing that can be shown.'),
            SiteIconProblem::SvgTooLarge       => sprintf(__('The settings are saved, but the SVG file of the icon is larger than %d KB.'), UpdateSiteIconUseCase::SVG_MAX_BYTES / 1024),
            SiteIconProblem::SvgWithoutPicture => __('The settings are saved, but the SVG icon was not: upload the main picture of the icon with it.'),
        };
    }

    private function previewError(SitePreviewProblem $problem): string
    {
        return match ($problem) {
            SitePreviewProblem::NotUploaded  => __('The settings are saved, but the picture for link previews did not arrive. Choose the file again.'),
            SitePreviewProblem::TooLarge     => sprintf(__('The settings are saved, but the picture for link previews is larger than %d MB.'), UpdateSitePreviewUseCase::MAX_BYTES / 1024 / 1024),
            SitePreviewProblem::NotAPicture  => __('The settings are saved, but the picture for link previews must be PNG, JPEG or WebP.'),
            SitePreviewProblem::TooSmall     => sprintf(
                __('The settings are saved, but the picture for link previews is smaller than %d×%d pixels.'),
                UpdateSitePreviewUseCase::MIN_WIDTH,
                UpdateSitePreviewUseCase::MIN_HEIGHT
            ),
            SitePreviewProblem::NotProcessed => __('The settings are saved, but the picture for link previews could not be processed.'),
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
            privacyPolicyUrl: trim($request->body('privacy_policy_url', '')),
            termsOfUseUrl: trim($request->body('terms_of_use_url', '')),
            personalDataPolicyUrl: trim($request->body('personal_data_policy_url', '')),
            cookiePolicyUrl: trim($request->body('cookie_policy_url', '')),
            publicProfiles: (bool) $request->bodyInt('public_profiles'),
            siteShortName: trim($request->body('site_short_name', '')),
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
                'icon_max_bytes'  => UpdateSiteIconUseCase::MAX_BYTES,
                'icon_min_side'   => UpdateSiteIconUseCase::MIN_SIDE,
                'preview_limits'  => [
                    'width'      => UpdateSitePreviewUseCase::WIDTH,
                    'height'     => UpdateSitePreviewUseCase::HEIGHT,
                    'min_width'  => UpdateSitePreviewUseCase::MIN_WIDTH,
                    'min_height' => UpdateSitePreviewUseCase::MIN_HEIGHT,
                    'max_bytes'  => UpdateSitePreviewUseCase::MAX_BYTES,
                ],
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
            'timeshift'               => $timeShift,
            'meta_title'              => (string) config('johncms.meta_title', ''),
            'meta_key'                => (string) config('johncms.meta_key', ''),
            'meta_desc'               => (string) config('johncms.meta_desc', ''),
            'privacy_policy_url'      => (string) config('johncms.privacy_policy_url', ''),
            'terms_of_use_url'        => (string) config('johncms.terms_of_use_url', ''),
            'personal_data_policy_url' => (string) config('johncms.personal_data_policy_url', ''),
            'cookie_policy_url'       => (string) config('johncms.cookie_policy_url', ''),
            'skindef'                 => (string) config('johncms.skindef', 'default'),
            'public_profiles'         => (bool) config('johncms.public_profiles', false),
            'site_logo_url'           => (string) config('johncms.site_logo_url', ''),
            'site_short_name'         => (string) config('johncms.site_short_name', ''),
            'site_icon_url'           => (string) config('johncms.site_icon.urls.' . SiteIconFile::Icon192->value, ''),
            'preview_url'             => (string) config('johncms.og_image', ''),
            'site_icon_svg_url'       => (string) config('johncms.site_icon_svg_url', ''),
        ];
    }
}
