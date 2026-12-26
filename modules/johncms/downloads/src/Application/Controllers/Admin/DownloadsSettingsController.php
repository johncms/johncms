<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Downloads\Application\Exceptions\SettingsFormException;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\UseCases\UpdateDownloadsSettingsUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;
use Johncms\NavChain;

/**
 * The settings of the downloads in the panel. They change the site as a whole, so they are for
 * whoever manages the settings of the site.
 */
final readonly class DownloadsSettingsController
{
    private const string URL = DownloadsAdminTabs::SETTINGS_URL;

    public function __construct(
        private NavChain $navChain,
        private DownloadsSettingsRepositoryInterface $settings,
        private UpdateDownloadsSettingsUseCase $updateSettings,
        private Session $session,
        private DownloadsAdminTabs $tabs,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->render($this->settings->commentsEnabled(), $this->settings->indexMeta());
    }

    public function save(Request $request): ViewResponse
    {
        $comments = $request->hasBody('comments');
        $meta = new MetaTags($request->body('meta_title'), $request->body('meta_description'));

        try {
            $this->updateSettings->execute($comments, $meta);
        } catch (SettingsFormException $e) {
            return $this->render($comments, $meta, '', $e->errors);
        } catch (ConfigWriteException) {
            return $this->render($comments, $meta, __('ERROR: Can not write file `system.local.php`'));
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function render(bool $comments, MetaTags $meta, string $errorMessage = '', array $errors = []): ViewResponse
    {
        $heading = __('Downloads');
        $title = __('Settings');
        $this->navChain->add($heading, '/admin/downloads');
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/settings.twig', [
            'title'           => $title . ' — ' . $heading,
            'page_title'      => $heading,
            'module_menu'     => ['/admin/downloads' => true],
            'tabs'            => $this->tabs->build(DownloadsAdminTabs::SETTINGS),
            'comments'        => $comments,
            'meta'            => $meta,
            'errors'          => $errors,
            'form_action'     => self::URL,
            'list_url'        => '/admin/downloads',
            'error_message'   => $errorMessage,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
