<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Settings;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\DTO\ReactionSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateReactionSettingsUseCase;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\NavChain;
use Johncms\Reactions\ReactionCatalog;
use Johncms\Reactions\ReactionSettings;

/** The reactions under the posts: whether they are on, which smilies they are, how many show. */
final readonly class ReactionSettingsController
{
    private const string URL = '/admin/settings/reactions';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private ReactionSettings $settings,
        private ReactionCatalog $catalog,
        private UpdateReactionSettingsUseCase $updateSettings,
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
                new ReactionSettingsDTO(
                    enabled: $request->hasBody('enabled'),
                    allowed: array_values(array_filter($request->bodyList('allowed'), is_string(...))),
                    maxKinds: $request->bodyInt('max_kinds'),
                    visibleChips: $request->bodyInt('visible_chips'),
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
        $title = __('Reactions');
        $this->navChain->add(__('Settings'), '/admin/settings');
        $this->navChain->add($title);

        $candidates = $this->catalog->candidates();
        $chosen = [];
        foreach ($this->catalog->all() as $reaction) {
            $chosen[] = ['code' => $reaction->code, 'picture' => $reaction->picture];
        }
        $offered = [];
        foreach ($candidates as $code => $picture) {
            $offered[] = ['code' => $code, 'picture' => $picture];
        }

        return new ViewResponse(
            '@admin/reaction-settings.twig',
            [
                'title'           => $title,
                'page_title'      => __('Settings'),
                'sys_menu'        => ['settings' => true],
                'form_action'     => self::URL,
                'enabled'         => $this->settings->enabled(),
                'max_kinds'       => $this->settings->maxKinds(),
                'visible_chips'   => $this->settings->visibleChips(),
                'max_allowed'     => ReactionSettings::MAX_ALLOWED,
                'chosen'          => $chosen,
                'offered'         => $offered,
                'error_message'   => $errorMessage,
                'success_message' => (string) $this->session->getFlash('success_message'),
            ]
        );
    }
}
