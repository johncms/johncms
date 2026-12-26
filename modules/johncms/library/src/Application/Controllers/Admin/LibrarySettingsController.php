<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\Exceptions\SettingsFormException;
use Johncms\Modules\Library\Application\UseCases\UpdateLibrarySettingsUseCase;
use Johncms\Modules\Library\Application\View\LibraryAdminTabs;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use Johncms\NavChain;
use Johncms\Seo\MetaTags;

/**
 * The settings of the library in the panel. They change the site as a whole, so they are for
 * whoever manages the settings of the site.
 */
final readonly class LibrarySettingsController
{
    private const string URL = LibraryAdminTabs::SETTINGS_URL;

    public function __construct(
        private NavChain $navChain,
        private LibrarySettingsRepositoryInterface $settings,
        private UpdateLibrarySettingsUseCase $updateSettings,
        private Session $session,
        private LibraryAdminTabs $tabs,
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
        $heading = __('Library');
        $title = __('Settings');
        $this->navChain->add($heading, ArticleListControls::PATH);
        $this->navChain->add($title);

        return new ViewResponse('@library/admin/settings.twig', [
            'title'           => $title . ' — ' . $heading,
            'page_title'      => $heading,
            'module_menu'     => [ArticleListControls::PATH => true],
            'tabs'            => $this->tabs->build(LibraryAdminTabs::SETTINGS),
            'comments'        => $comments,
            'meta'            => $meta,
            'errors'          => $errors,
            'form_action'     => self::URL,
            'list_url'        => ArticleListControls::PATH,
            'error_message'   => $errorMessage,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
