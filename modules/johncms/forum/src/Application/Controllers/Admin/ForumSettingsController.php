<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Controllers\Admin;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Forum\Application\DTO\ForumSettingsDTO;
use Johncms\Modules\Forum\Application\UseCases\UpdateForumSettingsUseCase;
use Johncms\Modules\Forum\Domain\Repository\ForumConfigRepositoryInterface;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;

final readonly class ForumSettingsController
{
    private const URL = '/admin/forum/settings';

    public function __construct(
        private NavChain $navChain,
        private UpdateForumSettingsUseCase $updateForumSettings,
        private ForumConfigRepositoryInterface $configRepository,
        private Session $session,
    ) {
    }

    public function form(): ViewResponse
    {
        return $this->renderForm();
    }

    public function save(Request $request): ViewResponse
    {
        $dto = new ForumSettingsDTO(
            fileCounters: $request->hasBody('file_counters'),
            maxFilesPerPost: ForumSettingsDTO::clampMaxFiles($request->bodyInt('max_files_per_post', ForumSettingsDTO::DEFAULT_MAX_FILES)),
            topicKeywords: trim($request->body('topic_keywords', '')),
            topicDescription: trim($request->body('topic_description', '')),
            sectionKeywords: trim($request->body('section_keywords', '')),
            sectionDescription: trim($request->body('section_description', '')),
            forumKeywords: trim($request->body('forum_keywords', '')),
            forumDescription: trim($request->body('forum_description', '')),
            homepageQuantity: ForumSettingsDTO::clampHomepageQuantity($request->bodyInt('homepage_quantity', ForumSettingsDTO::DEFAULT_HOMEPAGE_QUANTITY)),
            homepageShow: $request->hasBody('homepage_show'),
        );

        try {
            $this->updateForumSettings->execute($dto);
        } catch (ConfigWriteException) {
            return $this->renderForm(__('ERROR: Can not write file `forum.local.php`'));
        }

        $this->session->flash('success_message', __('Settings are saved successfully'));
        redirect(self::URL);
    }

    private function renderForm(string $errorMessage = ''): ViewResponse
    {
        $title = __('Forum Settings');
        $this->navChain->add(__('Forum'), '/admin/forum');
        $this->navChain->add($title);

        return new ViewResponse('@forum/admin/settings.twig', [
            'title'                 => $title,
            'page_title'            => $title,
            'module_menu'           => ['forum' => true],
            'settings'              => ForumSettingsDTO::fromArray($this->configRepository->getSettings()),
            'max_files_limit'       => ForumSettingsDTO::MAX_FILES_LIMIT,
            'max_homepage_quantity' => ForumSettingsDTO::MAX_HOMEPAGE_QUANTITY,
            'form_action'           => self::URL,
            'list_url'              => '/admin/forum',
            'error_message'         => $errorMessage,
            'success_message'       => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
