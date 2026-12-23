<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Dom\HTMLDocument;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The system settings screen. Read-only on purpose, like the other settings screens: saving
 * writes system.local.php, the configuration the rest of the suite runs with.
 */
final class SystemSettingsPageTest extends FunctionalTestCase
{
    public function testTheTimeOfTheSiteIsPickedFromTheShifts(): void
    {
        $content = $this->page();
        $shift = (int) config('johncms.timeshift', 0);

        self::assertStringContainsString('<select id="timeshift" name="timeshift"', $content);
        self::assertMatchesRegularExpression('#<option value="' . $shift . '" selected>UTC[+−]\d+ · \d\d:\d\d</option>#u', $content);
        // From UTC−12 to UTC+14.
        self::assertStringContainsString('<option value="-12"', $content);
        self::assertStringContainsString('<option value="14"', $content);
    }

    public function testTheSettingThatNothingReadsIsGone(): void
    {
        self::assertStringNotContainsString('name="gz"', $this->page());
    }

    public function testTheButtonsStayInView(): void
    {
        self::assertStringContainsString('admin-form-footer--sticky', $this->page());
    }

    public function testTheSettingsAreTabsOfOnePage(): void
    {
        foreach (['/admin/settings' => '/admin/settings', '/admin/settings/mail' => '/admin/settings/mail', '/admin/settings/sign-in' => '/admin/settings/sign-in'] as $page => $active) {
            $content = (string) $this->handleRequest($page, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

            self::assertMatchesRegularExpression('#class="nav-link active" href="' . preg_quote($active, '#') . '"\s*aria-current="page"#', $content, $page);
            self::assertStringContainsString('href="/admin/settings/captcha"', $content, $page);
        }
    }

    public function testTheSignInServicesMovedFromTheSecuritySection(): void
    {
        $response = $this->handleRequest('/admin/auth/providers', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));

        self::assertSame(404, $response->getStatusCode());
    }

    public function testTheWelcomeTextIsAnIndependentPlainTextSetting(): void
    {
        $content = $this->withConfig(['johncms' => ['homepage_welcome' => '<b>Welcome</b>']], fn (): string => $this->page());

        self::assertStringContainsString('name="homepage_welcome"', $content);
        self::assertStringContainsString('&lt;b&gt;Welcome&lt;/b&gt;</textarea>', $content);
        self::assertStringContainsString('name="meta_desc"', $content);
    }

    public function testTheLogoIsUploadedWithTheForm(): void
    {
        $content = $this->withConfig(['johncms' => ['site_logo_url' => '']], fn (): string => $this->page());

        self::assertStringContainsString('enctype="multipart/form-data"', $content);
        self::assertStringContainsString('<input type="file" id="logo" name="logo"', $content);
        // Nothing to remove while the site has no logo.
        self::assertStringNotContainsString('name="remove_logo"', $content);
    }

    public function testTheCurrentLogoIsShownAndCanBeRemoved(): void
    {
        $content = $this->withConfig(['johncms' => ['site_logo_url' => '/upload/site/logo-abc.png']], fn (): string => $this->page());

        self::assertStringContainsString('<img src="/upload/site/logo-abc.png"', $content);
        self::assertStringContainsString('name="remove_logo"', $content);
    }

    public function testThePanelShowsTheLogoOfTheSite(): void
    {
        $content = $this->withConfig(['johncms' => ['site_logo_url' => '']], fn (): string => $this->page());
        self::assertStringContainsString('<span class="admin-sidebar__brand-mark">J</span>', $content);

        $content = $this->withConfig(['johncms' => ['site_logo_url' => '/upload/site/logo-abc.png']], fn (): string => $this->page());
        self::assertStringContainsString('<img class="admin-sidebar__brand-logo" src="/upload/site/logo-abc.png"', $content);
        self::assertStringNotContainsString('admin-sidebar__brand-mark', $content);
    }

    public function testTheCardsOfTheMembersAreSwitchedHere(): void
    {
        foreach ([1 => true, 0 => false] as $setting => $checked) {
            $content = $this->withConfig(['johncms' => ['public_profiles' => $setting]], fn (): string => $this->page());

            self::assertSame(1, preg_match('#<input[^>]*name="public_profiles"[^>]*>#', $content, $input));
            self::assertSame($checked, str_contains($input[0], 'checked'));
        }
    }

    public function testTheFieldsAreGroupedByWhatTheyAreAbout(): void
    {
        $page = HTMLDocument::createFromString($this->page(), LIBXML_NOERROR);
        $cards = [];
        foreach ($page->querySelectorAll('#settings-form .col-lg-8 .card') as $card) {
            $names = [];
            foreach ($card->querySelectorAll('input[name], select[name], textarea[name]') as $field) {
                $names[] = (string) $field->getAttribute('name');
            }
            // The switches that remove a picture depend on what the site has uploaded.
            $cards[] = array_values(array_filter($names, static fn(string $name): bool => ! str_starts_with($name, 'remove_')));
        }

        self::assertSame(
            [
                ['copyright', 'site_short_name', 'homeurl', 'madm'],
                ['skindef', 'logo', 'icon', 'icon_svg', 'preview'],
                ['homepage_welcome', 'meta_title', 'meta_desc', 'meta_key'],
                ['privacy_policy_url', 'terms_of_use_url', 'personal_data_policy_url', 'cookie_policy_url'],
            ],
            $cards
        );
    }

    public function testRegistrationIsSetBesideTheSignInServices(): void
    {
        $settings = ['user_email_required' => 1, 'user_email_confirmation' => 0, 'registration_moderation' => true];
        $content = $this->withConfig(
            ['johncms' => $settings],
            fn (): string => (string) $this->handleRequest('/admin/settings/sign-in', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent()
        );
        $page = HTMLDocument::createFromString($content, LIBXML_NOERROR);
        $general = $this->page();

        foreach ($settings as $name => $enabled) {
            $switch = $page->querySelector('#sign-in-form input[name="' . $name . '"]');
            self::assertNotNull($switch, $name);
            self::assertSame((bool) $enabled, $switch->hasAttribute('checked'), $name);
            self::assertStringNotContainsString('name="' . $name . '"', $general);
        }
    }

    public function testThePictureOfLinkPreviewsIsShownAndCanBeRemoved(): void
    {
        $content = $this->withConfig(['johncms' => ['og_image' => '']], fn (): string => $this->page());
        self::assertStringNotContainsString('name="remove_preview"', $content);

        $content = $this->withConfig(['johncms' => ['og_image' => '/upload/site/preview-abc.jpg']], fn (): string => $this->page());
        self::assertStringContainsString('<img src="/upload/site/preview-abc.jpg"', $content);
        self::assertStringContainsString('name="remove_preview"', $content);
    }

    private function page(): string
    {
        $response = $this->handleRequest('/admin/settings', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return (string) $response->getContent();
    }
}
