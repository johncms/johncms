<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Settings;

use Johncms\Auth\RegistrationSettings;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\DTO\RegistrationSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\GetExternalProvidersUseCase;
use Johncms\Modules\Admin\Application\UseCases\UpdateExternalProvidersUseCase;
use Johncms\Modules\Admin\Application\UseCases\UpdateRegistrationSettingsUseCase;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\NavChain;

/**
 * How an account is opened, and the application keys of the sign-in services.
 *
 * Whoever installs a module adding a provider should not have to edit a config file, and they
 * should not have to guess the callback address either — it is on the screen, ready to be pasted
 * into the settings of the application at the provider.
 */
final readonly class ExternalProvidersController
{
    private const URL = '/admin/settings/sign-in';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private GetExternalProvidersUseCase $getProviders,
        private UpdateExternalProvidersUseCase $updateProviders,
        private UpdateRegistrationSettingsUseCase $updateRegistration,
        private RegistrationSettings $registrationSettings,
        private SiteBaseUrl $siteUrl,
    ) {
    }

    public function index(Request $request): ViewResponse
    {
        return $this->renderForm($request);
    }

    public function save(Request $request): ViewResponse
    {
        try {
            $this->updateRegistration->execute(
                new RegistrationSettingsDTO(
                    emailRequired: (bool) $request->bodyInt('user_email_required'),
                    emailConfirmation: (bool) $request->bodyInt('user_email_confirmation'),
                    moderation: (bool) $request->bodyInt('registration_moderation'),
                )
            );
        } catch (ConfigWriteException) {
            return $this->renderForm($request, __('ERROR: Can not write file `system.local.php`'));
        }

        /** @var array<string, array<string, mixed>> $input */
        $input = $request->request->all('providers');
        $providers = [];

        foreach ($input as $key => $values) {
            $providers[(string) $key] = [
                'client_id'     => (string) ($values['client_id'] ?? ''),
                'client_secret' => (string) ($values['client_secret'] ?? ''),
                'enabled'       => ! empty($values['enabled']),
            ];
        }

        $this->updateProviders->execute($providers);
        $this->session->flash('success_message', __('Changes saved successfully'));

        redirect(self::URL);
    }

    private function renderForm(Request $request, string $errorMessage = ''): ViewResponse
    {
        $title = __('Registration and sign-in');
        $this->navChain->add(__('Settings'), '/admin/settings');
        $this->navChain->add($title);

        return new ViewResponse(
            '@admin/external-providers.twig',
            [
                'title'           => $title,
                'page_title'      => __('Settings'),
                'sys_menu'        => ['settings' => true],
                'form_action'     => self::URL,
                // The same address the flow sends, resolved in one place: a callback registered
                // at the provider that differs from the one we send is refused by it.
                'providers'       => $this->getProviders->execute($this->siteUrl->resolve($request)),
                'registration'    => [
                    'user_email_required'     => (bool) config('johncms.user_email_required', false),
                    'user_email_confirmation' => $this->registrationSettings->emailConfirmationRequired(),
                    'registration_moderation' => $this->registrationSettings->moderationEnabled(),
                ],
                'error_message'   => $errorMessage,
                'success_message' => (string) $this->session->getFlash('success_message'),
            ]
        );
    }
}
