<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Settings;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Mentions\MentionLimits;
use Johncms\Modules\Admin\Application\DTO\MentionSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateMentionSettingsUseCase;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\NavChain;

/** The limits that keep @login mentions from being a way to spam the members. */
final readonly class MentionSettingsController
{
    private const string URL = '/admin/settings/mentions';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private MentionLimits $limits,
        private UpdateMentionSettingsUseCase $updateSettings,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->renderForm();
    }

    public function save(Request $request): ViewResponse
    {
        try {
            $this->updateSettings->execute(
                new MentionSettingsDTO(
                    maxPerText: $request->bodyInt('max_per_text'),
                    perHour: $request->bodyInt('per_hour'),
                    minAccountAgeHours: $request->bodyInt('min_account_age_hours'),
                )
            );
        } catch (ConfigWriteException) {
            return $this->renderForm(__('ERROR: Can not write file `system.local.php`'));
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    private function renderForm(string $errorMessage = ''): ViewResponse
    {
        $title = __('Mentions');
        $this->navChain->add(__('Settings'), '/admin/settings');
        $this->navChain->add($title);

        return new ViewResponse(
            '@admin/mention-settings.twig',
            [
                'title'           => $title,
                'page_title'      => __('Settings'),
                'sys_menu'        => ['settings' => true],
                'form_action'     => self::URL,
                'fields'          => [
                    [
                        'name'  => 'max_per_text',
                        'label' => __('Mentions in one message'),
                        'unit'  => __('users'),
                        'value' => $this->limits->maxPerText(),
                        'max'   => UpdateMentionSettingsUseCase::MAX_PER_TEXT,
                        'hint'  => __('A message naming more people is not sent: the form asks to remove some.'),
                    ],
                    [
                        'name'  => 'per_hour',
                        'label' => __('Notifications per hour'),
                        'unit'  => __('per hour'),
                        'value' => $this->limits->perHour(),
                        'max'   => UpdateMentionSettingsUseCase::MAX_PER_HOUR,
                        'hint'  => __('How many members one author may notify by mentions in an hour. The message is posted anyway; those over the limit are not notified.'),
                    ],
                    [
                        'name'  => 'min_account_age_hours',
                        'label' => __('Age of the account'),
                        'unit'  => __('hours'),
                        'value' => $this->limits->minAccountAgeHours(),
                        'max'   => UpdateMentionSettingsUseCase::MAX_ACCOUNT_AGE_HOURS,
                        'hint'  => __('The mentions of a newer account notify nobody: a bot that has just signed up cannot call the members.'),
                    ],
                ],
                'error_message'   => $errorMessage,
                'success_message' => (string) $this->session->getFlash('success_message'),
            ]
        );
    }
}
