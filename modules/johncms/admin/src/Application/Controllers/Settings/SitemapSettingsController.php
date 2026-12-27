<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Settings;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\DTO\SitemapSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateSitemapSettingsUseCase;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\NavChain;
use Johncms\Sitemap\SitemapSettings;

/** Addresses the administrator takes out of the sitemap and adds to it. */
final readonly class SitemapSettingsController
{
    private const string URL = '/admin/settings/sitemap';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private SitemapSettings $settings,
        private UpdateSitemapSettingsUseCase $updateSettings,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->renderForm(new SitemapSettingsDTO($this->settings->excluded(), $this->settings->additional()));
    }

    public function save(Request $request): ViewResponse
    {
        $settings = SitemapSettingsDTO::fromText($request->body('excluded'), $request->body('additional'));

        $errors = $this->validate($settings);
        if ($errors !== []) {
            return $this->renderForm($settings, $errors);
        }

        try {
            $this->updateSettings->execute($settings);
        } catch (ConfigWriteException) {
            return $this->renderForm($settings, errorMessage: __('ERROR: Can not write file `system.local.php`'));
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    /**
     * The domain is not checked on purpose: a site may answer at several of them.
     *
     * @return array<string, list<string>>
     */
    private function validate(SitemapSettingsDTO $settings): array
    {
        $errors = [];
        foreach (['excluded' => $settings->excluded, 'additional' => $settings->additional] as $field => $addresses) {
            foreach ($addresses as $address) {
                if (preg_match('~^(/(?!/)|https?://[^/])~i', $address) !== 1) {
                    $errors[$field][] = __('The address must start with "/", "http://" or "https://": %s', $address);
                } elseif ($field === 'additional' && str_contains($address, '*')) {
                    $errors[$field][] = __('An address to add cannot contain "*": %s', $address);
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function renderForm(SitemapSettingsDTO $settings, array $errors = [], string $errorMessage = ''): ViewResponse
    {
        $title = __('Sitemap');
        $this->navChain->add(__('Settings'), '/admin/settings');
        $this->navChain->add($title);

        return new ViewResponse(
            '@admin/sitemap-settings.twig',
            [
                'title'           => $title,
                'page_title'      => __('Settings'),
                'sys_menu'        => ['settings' => true],
                'form_action'     => self::URL,
                'excluded'        => implode("\n", $settings->excluded),
                'additional'      => implode("\n", $settings->additional),
                'errors'          => $errors,
                'error_message'   => $errorMessage,
                'success_message' => (string) $this->session->getFlash('success_message'),
            ]
        );
    }
}
