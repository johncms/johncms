<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Profile\Application\DTO\UpdateForumSettingsCommand;
use Johncms\Modules\Profile\Application\DTO\UpdateMailSettingsCommand;
use Johncms\Modules\Profile\Application\DTO\UpdateUserSettingsCommand;
use Johncms\Modules\Profile\Application\UseCases\ForumSettingsUseCase;
use Johncms\Modules\Profile\Application\UseCases\MailSettingsUseCase;
use Johncms\Modules\Profile\Application\UseCases\UserSettingsUseCase;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\System\i18n\LocaleResolver;
use Johncms\Users\PublicProfiles;

final readonly class SettingsController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private UserSettingsUseCase $userSettingsUseCase,
        private ForumSettingsUseCase $forumSettingsUseCase,
        private MailSettingsUseCase $mailSettingsUseCase,
        private Session $session,
        private LocaleResolver $localeResolver,
        private PublicProfiles $publicProfiles,
    ) {
    }

    public function general(): ViewResponse
    {
        $config = config('johncms');

        $data = [
            'buttons'     => $this->buttons('general'),
            'user_config' => $this->currentUser->user()->config,
            'site_lng'    => $config['lng'],
            'lng_list'        => [],
            'user_lng'        => '',
            'form_action'     => '/profile/settings',
            'system_time'     => date('H:i', time() + ($config['timeshift'] + $this->currentUser->user()->set_user->timeshift) * 3600),
            'success_message' => $this->pullFlash(),
            'public_profiles' => $this->publicProfiles->enabled(),
        ];

        if (count($config['lng_list']) > 1) {
            $data['user_lng'] = $this->currentUser->user()->set_user->lng ?? $config['lng'];
            $data['lng_list'] = $config['lng_list'];
        }

        return $this->renderPage('@profile/public/settings.twig', $data);
    }

    public function saveGeneral(Request $request): ViewResponse
    {
        $command = new UpdateUserSettingsCommand(
            timeshift: $request->bodyInt('timeshift'),
            directUrl: $request->hasBody('directUrl'),
            youtube: $request->hasBody('youtube'),
            mentions: $request->hasBody('mentions'),
            publicProfile: $this->publicProfiles->enabled() ? $request->hasBody('publicProfile') : null,
            publicDetails: $this->publicProfiles->enabled() ? $request->hasBody('publicDetails') : null,
            fieldHeight: $request->bodyInt('fieldHeight', 3),
            kmess: $request->bodyInt('kmess', 10),
            lng: trim($request->body('iso', '')),
        );

        $selectedLng = $this->userSettingsUseCase->save($command, $this->currentUser->user());
        if ($selectedLng !== null) {
            $this->localeResolver->remember($selectedLng);
        }

        $this->session->flash('set_ok', true);
        redirect('/profile/settings');
    }

    public function resetGeneral(): ViewResponse
    {
        $this->userSettingsUseCase->reset($this->currentUser->user());
        $this->session->flash('reset_ok', true);
        redirect('/profile/settings');
    }

    public function forum(): ViewResponse
    {
        return $this->renderForumView($this->forumSettingsUseCase->getCurrent($this->currentUser->user()), $this->session->getFlash('profile.settings.forum'));
    }

    public function saveForum(Request $request): ViewResponse
    {
        $command = new UpdateForumSettingsCommand(
            upfp: $request->hasBody('upfp'),
        );

        $this->forumSettingsUseCase->save($command, $this->currentUser->user());
        $this->session->flash('profile.settings.forum', __('Settings saved successfully'));
        redirect('/profile/settings/forum');
    }

    public function resetForum(): ViewResponse
    {
        $this->forumSettingsUseCase->reset($this->currentUser->user());
        $this->session->flash('profile.settings.forum', __('Default settings are set'));
        redirect('/profile/settings/forum');
    }

    public function mail(): ViewResponse
    {
        return $this->renderMailView($this->mailSettingsUseCase->getCurrent($this->currentUser->user()), $this->session->getFlash('profile.settings.mail'));
    }

    public function saveMail(Request $request): ViewResponse
    {
        $command = new UpdateMailSettingsCommand(
            access: $request->bodyInt('access'),
        );

        $this->mailSettingsUseCase->save($command, $this->currentUser->user());
        $this->session->flash('profile.settings.mail', __('Settings saved successfully'));
        redirect('/profile/settings/mail');
    }

    /**
     * @param array<string, mixed> $setForum
     */
    private function renderForumView(array $setForum, ?string $successMessage): ViewResponse
    {
        return $this->renderPage(
            '@profile/public/forum-settings.twig',
            [
                'buttons'         => $this->buttons('forum'),
                'form_action'     => '/profile/settings/forum',
                'set_forum'       => $setForum,
                'success_message' => $successMessage,
            ]
        );
    }

    /**
     * @param array<string, mixed> $setMail
     */
    private function renderMailView(array $setMail, ?string $successMessage): ViewResponse
    {
        return $this->renderPage(
            '@profile/public/mail-settings.twig',
            [
                'buttons'         => $this->buttons('mail'),
                'form_action'     => '/profile/settings/mail',
                'set_mail_user'   => $setMail,
                'success_message' => $successMessage,
            ]
        );
    }

    /**
     * Every tab is the same page, "Settings": the tabs name the section, the heading and the
     * breadcrumbs do not repeat it.
     *
     * @param array<string, mixed> $data
     */
    private function renderPage(string $template, array $data): ViewResponse
    {
        $title = __('Settings');
        $this->navChain->add(__('My Account'), '/profile/account');
        $this->navChain->add($title);

        return new ViewResponse(
            $template,
            $data + [
                'title'      => $title,
                'page_title' => $title,
            ]
        );
    }

    /**
     * @return list<array{url: string, name: string, active: bool}>
     */
    private function buttons(string $active): array
    {
        return [
            [
                'url'    => '/profile/settings',
                'name'   => __('General'),
                'active' => $active === 'general',
            ],
            [
                'url'    => '/profile/settings/forum',
                'name'   => __('Forum'),
                'active' => $active === 'forum',
            ],
            [
                'url'    => '/profile/settings/mail',
                'name'   => __('Messages'),
                'active' => $active === 'mail',
            ],
        ];
    }

    private function pullFlash(): ?string
    {
        if ($this->session->getFlash('set_ok')) {
            return __('Settings saved successfully');
        }

        if ($this->session->getFlash('reset_ok')) {
            return __('Default settings are set');
        }

        return null;
    }
}
