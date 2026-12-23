<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Album\Application\UseCases\UpdateAlbumSettingsUseCase;
use Johncms\Modules\Album\Domain\Repository\AlbumSettingsRepositoryInterface;
use Johncms\NavChain;

/**
 * The settings of the albums in the panel, the only screen the module has there. They change the
 * site as a whole, so they are for whoever manages the settings of the site.
 */
final readonly class AlbumSettingsController
{
    public const string URL = '/admin/album/settings';

    public function __construct(
        private NavChain $navChain,
        private AlbumSettingsRepositoryInterface $settings,
        private UpdateAlbumSettingsUseCase $updateSettings,
        private Session $session,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->render('');
    }

    public function save(Request $request): ViewResponse
    {
        try {
            $this->updateSettings->execute($request->hasBody('comments'));
        } catch (ConfigWriteException) {
            return $this->render(__('ERROR: Can not write file `system.local.php`'));
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    private function render(string $errorMessage): ViewResponse
    {
        $heading = __('Photo Albums');
        $title = __('Settings');
        $this->navChain->add($heading);
        $this->navChain->add($title);

        return new ViewResponse('@album/admin/settings.twig', [
            'title'           => $title . ' — ' . $heading,
            'page_title'      => $heading,
            'module_menu'     => [self::URL => true],
            'comments'        => $this->settings->commentsEnabled(),
            'form_action'     => self::URL,
            'error_message'   => $errorMessage,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
