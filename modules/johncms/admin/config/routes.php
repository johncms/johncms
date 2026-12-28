<?php

declare(strict_types=1);

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Admin\Application\Controllers\Access\AuthLogController;
use Johncms\Modules\Admin\Application\Controllers\Settings\ExternalProvidersController;
use Johncms\Modules\Admin\Application\Controllers\Access\RolesController;
use Johncms\Modules\Admin\Application\Controllers\Access\UserRolesController;
use Johncms\Modules\Admin\Application\Controllers\DashboardController;
use Johncms\Modules\Admin\Application\Controllers\LogoutController;
use Johncms\Modules\Admin\Application\Controllers\Ip\IpSearchController;
use Johncms\Modules\Admin\Application\Controllers\Ip\IpWhoisController;
use Johncms\Modules\Admin\Application\Controllers\Languages\LanguageCoverageController;
use Johncms\Modules\Admin\Application\Controllers\Languages\LanguagesController;
use Johncms\Modules\Admin\Application\Controllers\Settings\AdsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\AntifloodSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\CountersController;
use Johncms\Modules\Admin\Application\Controllers\Settings\CaptchaSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\MentionSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\ReactionSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\EditorImageSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\MailSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\SitemapSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Settings\SystemSettingsController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileyBulkController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileyFormController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileySetController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileySetDeleteController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileySetFormController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileySetListController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileySetOrderController;
use Johncms\Modules\Admin\Application\Controllers\Smilies\SmileyUploadController;
use Johncms\Modules\Admin\Application\Controllers\System\MaintenanceTasksController;
use Johncms\Modules\Admin\Application\Controllers\System\StyleGuideController;
use Johncms\Modules\Admin\Application\Controllers\System\SystemCheckController;
use Johncms\Modules\Admin\Application\Controllers\System\SystemUpdateController;
use Johncms\Modules\Admin\Application\Controllers\Content\CommentFeedController;
use Johncms\Modules\Admin\Application\Controllers\Users\AmnestyController;
use Johncms\Modules\Admin\Application\Controllers\Users\BanListController;
use Johncms\Modules\Admin\Application\Controllers\Users\DeleteUserController;
use Johncms\Modules\Admin\Application\Controllers\Users\KarmaController;
use Johncms\Modules\Admin\Application\Controllers\Users\RegistrationModerationController;
use Johncms\Modules\Admin\Application\Controllers\Users\UserBansController;
use Johncms\Modules\Admin\Application\Controllers\Users\UserCardController;
use Johncms\Modules\Admin\Application\Controllers\Users\UserCleanupController;
use Johncms\Modules\Admin\Application\Controllers\Users\UserEditController;
use Johncms\Modules\Admin\Application\Controllers\Users\UserListController;
use Johncms\Modules\Admin\Application\Controllers\Users\UserSessionsController;
use Johncms\Modules\Admin\Application\Controllers\Users\UsersController;
use Johncms\Modules\Admin\Application\Controllers\Modules\ModulesController;
use Johncms\Modules\Admin\Application\Controllers\Modules\ModuleUploadController;
use Johncms\Modules\Admin\Application\Middlewares\SuperAdminAccessMiddleware;
use Johncms\Modules\Admin\Application\Services\AdminPermissions;
use Johncms\Router\RouteCollection;

return static function (RouteCollection $router): void {
    // The sign-in screen of the panel: the one page of it that opens without admin.access.
    $router->map(['GET', 'POST'], '/admin/login', [UsersController::class, 'login'])
        ->name('admin.login')
        ->adminArea()
        ->withoutAdminAccess();

    $router->map(['GET', 'POST'], '/admin/system_check', [SystemCheckController::class, 'index'])
        ->name('admin.system_check')
        ->permission(AdminPermissions::SYSTEM_CHECK)
        ->adminArea();

    // The panel. The kernel asks admin.access of every page declared ->adminArea(); that alone
    // opens the dashboard, the visitor's own notifications and signing out. Every other screen
    // asks a permission of its own on top, so the right to enter can be given to the moderator
    // of one module. Group settings do not propagate into nested groups: each declares its own
    // permission and its own admin area.
    // Static segments are registered before the legacy catch-all below so they
    // win on first match (plain UrlMatcher, registration order).
    $adminGroup = $router->group('', function (RouteCollection $r): void {
        $r->get('/admin', DashboardController::class)->name('admin.index');
        $r->get('/admin/logout', [LogoutController::class, 'confirm'])->name('admin.logout');
        $r->post('/admin/logout', [LogoutController::class, 'logout'])->name('admin.logout.run');
        // Who may open these is decided by the admin.roles.manage permission rather than by the
        // group: an administrator holds it, and a role standing above the visitor's own is
        // listed but not opened.
        $r->get('/admin/roles', [RolesController::class, 'index'])->name('admin.roles');
        $r->get('/admin/roles/new', [RolesController::class, 'newForm'])->name('admin.roles.new');
        $r->post('/admin/roles/new', [RolesController::class, 'store'])->name('admin.roles.store');
        $r->get('/admin/roles/{id:number}/edit', [RolesController::class, 'editForm'])->name('admin.roles.edit');
        $r->post('/admin/roles/{id:number}/edit', [RolesController::class, 'update'])->name('admin.roles.update');
        $r->get('/admin/roles/{id:number}/delete', [RolesController::class, 'deleteConfirm'])->name('admin.roles.delete_confirm');
        $r->post('/admin/roles/{id:number}/delete', [RolesController::class, 'delete'])->name('admin.roles.delete');
        // Reading the trail is a permission of its own: it names who did what, which is more than
        // "may open the panel" is meant to grant.
        $r->get('/admin/auth-log', AuthLogController::class)
            ->name('admin.auth_log')
            ->permission(AdminPermissions::AUTH_LOG_VIEW);
        // What the comment feed lists is decided by its sources: each shows its comments to whoever
        // moderates them.
        $r->get('/admin/comments', CommentFeedController::class)->name('admin.comments');
        // The accounts. Who may change which account is decided further by the use cases: the
        // permission of the action and the place in the hierarchy, as for the profile of the site.
        $r->group('', function (RouteCollection $g): void {
            $g->get('/admin/users', UserListController::class)->name('admin.users');
            $g->get('/admin/users/{id:number}', UserCardController::class)->name('admin.users.view');
            $g->get('/admin/users/{id:number}/edit', [UserEditController::class, 'form'])->name('admin.users.edit');
            $g->post('/admin/users/{id:number}/edit', [UserEditController::class, 'save'])->name('admin.users.edit.save');
            $g->get('/admin/users/{id:number}/password', [UserEditController::class, 'passwordForm'])->name('admin.users.password');
            $g->post('/admin/users/{id:number}/password', [UserEditController::class, 'savePassword'])->name('admin.users.password.save');
            $g->get('/admin/users/{id:number}/reset-settings', [UserEditController::class, 'resetConfirm'])->name('admin.users.reset_settings');
            $g->post('/admin/users/{id:number}/reset-settings', [UserEditController::class, 'reset'])->name('admin.users.reset_settings.run');
            // The bans, by the rules of BanAccess, checked by the controller.
            $g->get('/admin/users/{id:number}/bans', [UserBansController::class, 'index'])->name('admin.users.bans');
            $g->get('/admin/users/{id:number}/bans/new', [UserBansController::class, 'createForm'])->name('admin.users.bans.new');
            $g->post('/admin/users/{id:number}/bans/new', [UserBansController::class, 'create'])->name('admin.users.bans.create');
            $g->get('/admin/users/{id:number}/bans/clear', [UserBansController::class, 'clearConfirm'])->name('admin.users.bans.clear');
            $g->post('/admin/users/{id:number}/bans/clear', [UserBansController::class, 'clear'])->name('admin.users.bans.clear.run');
            $g->get('/admin/users/{id:number}/bans/{banId:number}/lift', [UserBansController::class, 'liftConfirm'])->name('admin.users.bans.lift');
            $g->post('/admin/users/{id:number}/bans/{banId:number}/lift', [UserBansController::class, 'lift'])->name('admin.users.bans.lift.run');
            $g->get('/admin/users/{id:number}/bans/{banId:number}/delete', [UserBansController::class, 'deleteConfirm'])->name('admin.users.bans.delete');
            $g->post('/admin/users/{id:number}/bans/{banId:number}/delete', [UserBansController::class, 'delete'])->name('admin.users.bans.delete.run');
            $g->get('/admin/users/{id:number}/sessions', [UserSessionsController::class, 'index'])->name('admin.users.sessions');
            $g->post('/admin/users/{id:number}/sessions/revoke-all', [UserSessionsController::class, 'revokeAll'])->name('admin.users.sessions.revoke_all');
            $g->post('/admin/users/{id:number}/sessions/{sessionId:number}/revoke', [UserSessionsController::class, 'revoke'])->name('admin.users.sessions.revoke');
            $g->get('/admin/users/{id:number}/roles', [UserRolesController::class, 'form'])->name('admin.users.roles');
            $g->post('/admin/users/{id:number}/roles', [UserRolesController::class, 'save'])->name('admin.users.roles.save');
        })->permission(CorePermissions::USERS_VIEW)->adminArea();

        // Looking up an address names the accounts behind it.
        $r->group('', function (RouteCollection $g): void {
            $g->get('/admin/ip-whois', IpWhoisController::class)->name('admin.ip_whois');
            $g->get('/admin/ip-search', IpSearchController::class)->name('admin.ip_search');
            $g->get('/admin/ip-search/{mode}', IpSearchController::class)
                ->name('admin.ip_search.mode')
                ->requirements(['mode' => 'history']);
        })->permission(CorePermissions::USERS_ORIGIN_VIEW)->adminArea();

        $r->get('/admin/bans', BanListController::class)
            ->name('admin.bans')
            ->permission(CorePermissions::USERS_BANS_VIEW);

        $r->group('', function (RouteCollection $g): void {
            $g->post('/admin/registrations/approve', [RegistrationModerationController::class, 'approve'])->name('admin.registrations.approve');
            $g->post('/admin/registrations/confirm-email', [RegistrationModerationController::class, 'confirmEmail'])->name('admin.registrations.confirm_email');
            // Removing is confirmed first: the dialog says what would go (see the controller).
            $g->get('/admin/registrations/{id:number}/delete', [RegistrationModerationController::class, 'deleteConfirm'])->name('admin.registrations.delete_confirm');
            $g->get('/admin/registrations/delete-all', [RegistrationModerationController::class, 'deleteAllConfirm'])->name('admin.registrations.delete_all_confirm');
            $g->get('/admin/registrations/delete-by-ip', [RegistrationModerationController::class, 'deleteByIpConfirm'])->name('admin.registrations.delete_by_ip_confirm');
            $g->post('/admin/registrations/approve-all', [RegistrationModerationController::class, 'approveAll'])->name('admin.registrations.approve_all');
            $g->post('/admin/registrations/delete', [RegistrationModerationController::class, 'delete'])->name('admin.registrations.delete');
            $g->post('/admin/registrations/delete-all', [RegistrationModerationController::class, 'deleteAll'])->name('admin.registrations.delete_all');
            $g->post('/admin/registrations/delete-by-ip', [RegistrationModerationController::class, 'deleteByIp'])->name('admin.registrations.delete_by_ip');
        })->permission(CorePermissions::USERS_REGISTRATIONS_MODERATE)->adminArea();

        $r->group('', function (RouteCollection $g): void {
            $g->get('/admin/ads', [AdsController::class, 'index'])->name('admin.ads');
            $g->get('/admin/ads/new', [AdsController::class, 'newForm'])->name('admin.ads.new');
            $g->post('/admin/ads', [AdsController::class, 'store'])->name('admin.ads.store');
            $g->get('/admin/ads/clear', [AdsController::class, 'clearConfirm'])->name('admin.ads.clear_confirm');
            $g->post('/admin/ads/clear', [AdsController::class, 'clear'])->name('admin.ads.clear');
            $g->get('/admin/ads/{id:number}/edit', [AdsController::class, 'editForm'])->name('admin.ads.edit');
            $g->post('/admin/ads/{id:number}/up', [AdsController::class, 'up'])->name('admin.ads.up');
            $g->post('/admin/ads/{id:number}/down', [AdsController::class, 'down'])->name('admin.ads.down');
            $g->post('/admin/ads/{id:number}/toggle', [AdsController::class, 'toggle'])->name('admin.ads.toggle');
            $g->post('/admin/ads/{id:number}/restart', [AdsController::class, 'restart'])->name('admin.ads.restart');
            $g->get('/admin/ads/{id:number}/delete', [AdsController::class, 'deleteConfirm'])->name('admin.ads.delete_confirm');
            $g->post('/admin/ads/{id:number}/delete', [AdsController::class, 'delete'])->name('admin.ads.delete');
        })->permission(AdminPermissions::ADS_MANAGE)->adminArea();

        $r->group('', function (RouteCollection $g): void {
            $g->get('/admin/emoticons', SmileySetListController::class)->name('admin.emoticons');
            $g->get('/admin/emoticons/new', [SmileySetFormController::class, 'create'])->name('admin.emoticons.new');
            $g->post('/admin/emoticons/new', [SmileySetFormController::class, 'store'])->name('admin.emoticons.store');
            $g->get('/admin/emoticons/{id:number}', SmileySetController::class)->name('admin.emoticons.set');
            $g->get('/admin/emoticons/{id:number}/edit', [SmileySetFormController::class, 'edit'])->name('admin.emoticons.edit');
            $g->post('/admin/emoticons/{id:number}/edit', [SmileySetFormController::class, 'update'])->name('admin.emoticons.update');
            $g->post('/admin/emoticons/{id:number}/order', SmileySetOrderController::class)->name('admin.emoticons.order');
            $g->map(['GET', 'POST'], '/admin/emoticons/{id:number}/delete', SmileySetDeleteController::class)->name('admin.emoticons.delete');
            $g->post('/admin/emoticons/{id:number}/upload', SmileyUploadController::class)->name('admin.emoticons.upload');
            $g->post('/admin/emoticons/{id:number}/bulk', SmileyBulkController::class)->name('admin.emoticons.bulk');
            $g->get('/admin/emoticons/{id:number}/{smiley:number}/edit', [SmileyFormController::class, 'edit'])->name('admin.emoticons.smiley');
            $g->post('/admin/emoticons/{id:number}/{smiley:number}/edit', [SmileyFormController::class, 'update'])->name('admin.emoticons.smiley_update');
        })->permission(AdminPermissions::SMILIES_MANAGE)->adminArea();

        // The modules of the site. Deliberately outside the super-admin group: installing a
        // module is running its code here, which is a permission of its own, and requiring
        // admin.settings.manage on top would mean it cannot be handed out separately.
        $r->get('/admin/modules', [ModulesController::class, 'index'])
            ->name('admin.modules')
            ->permission(CorePermissions::MODULES_MANAGE);
        $r->get('/admin/modules/confirm', [ModulesController::class, 'confirm'])
            ->name('admin.modules.confirm')
            ->permission(CorePermissions::MODULES_MANAGE);
        $r->post('/admin/modules/run', [ModulesController::class, 'run'])
            ->name('admin.modules.run')
            ->permission(CorePermissions::MODULES_MANAGE);
        $r->get('/admin/modules/upload', [ModuleUploadController::class, 'form'])
            ->name('admin.modules.upload')
            ->permission(CorePermissions::MODULES_MANAGE);
        $r->post('/admin/modules/upload', [ModuleUploadController::class, 'upload'])
            ->name('admin.modules.upload.store')
            ->permission(CorePermissions::MODULES_MANAGE);

        // The components of the panel, for whoever builds a page of it: open to everyone let in.
        $r->get('/admin/style-guide', StyleGuideController::class)->name('admin.style_guide');

        // Everything that changes the site as a whole. Group middleware does not propagate
        // into nested groups, so SuperAdminAccessMiddleware is self-contained and asks for
        // admin.settings.manage on its own.
        $superGroup = $r->group('', function (RouteCollection $sr): void {
            $sr->get('/admin/settings', [SystemSettingsController::class, 'form'])->name('admin.settings');
            $sr->post('/admin/settings', [SystemSettingsController::class, 'save'])->name('admin.settings.save');
            $sr->get('/admin/settings/mail', [MailSettingsController::class, 'form'])->name('admin.settings.mail');
            $sr->post('/admin/settings/mail', [MailSettingsController::class, 'save'])->name('admin.settings.mail.save');
            $sr->post('/admin/settings/mail/test', [MailSettingsController::class, 'test'])->name('admin.settings.mail.test');
            $sr->get('/admin/settings/sign-in', [ExternalProvidersController::class, 'index'])
                ->name('admin.settings.sign_in');
            $sr->post('/admin/settings/sign-in', [ExternalProvidersController::class, 'save'])
                ->name('admin.settings.sign_in.save');
            $sr->get('/admin/settings/images', [EditorImageSettingsController::class, 'form'])
                ->name('admin.settings.images');
            $sr->post('/admin/settings/images', [EditorImageSettingsController::class, 'save'])
                ->name('admin.settings.images.save');
            $sr->get('/admin/settings/captcha', [CaptchaSettingsController::class, 'form'])->name('admin.settings.captcha');
            $sr->post('/admin/settings/captcha', [CaptchaSettingsController::class, 'save'])
                ->name('admin.settings.captcha.save');
            $sr->get('/admin/settings/mentions', [MentionSettingsController::class, 'form'])->name('admin.settings.mentions');
            $sr->post('/admin/settings/mentions', [MentionSettingsController::class, 'save'])
                ->name('admin.settings.mentions.save');
            $sr->get('/admin/settings/sitemap', [SitemapSettingsController::class, 'form'])->name('admin.settings.sitemap');
            $sr->post('/admin/settings/sitemap', [SitemapSettingsController::class, 'save'])
                ->name('admin.settings.sitemap.save');
            $sr->get('/admin/settings/reactions', [ReactionSettingsController::class, 'form'])->name('admin.settings.reactions');
            $sr->post('/admin/settings/reactions', [ReactionSettingsController::class, 'save'])
                ->name('admin.settings.reactions.save');
            $sr->get('/admin/antiflood', [AntifloodSettingsController::class, 'form'])->name('admin.antiflood');
            $sr->post('/admin/antiflood', [AntifloodSettingsController::class, 'save'])->name('admin.antiflood.save');

            $sr->get('/admin/counters', [CountersController::class, 'index'])->name('admin.counters');
            $sr->get('/admin/counters/new', [CountersController::class, 'newForm'])->name('admin.counters.new');
            $sr->post('/admin/counters', [CountersController::class, 'store'])->name('admin.counters.store');
            $sr->get('/admin/counters/{id:number}/edit', [CountersController::class, 'editForm'])->name('admin.counters.edit');
            $sr->post('/admin/counters/{id:number}/toggle', [CountersController::class, 'toggle'])->name('admin.counters.toggle');
            $sr->post('/admin/counters/{id:number}/up', [CountersController::class, 'up'])->name('admin.counters.up');
            $sr->post('/admin/counters/{id:number}/down', [CountersController::class, 'down'])->name('admin.counters.down');
            $sr->get('/admin/counters/{id:number}/delete', [CountersController::class, 'deleteConfirm'])->name('admin.counters.delete_confirm');
            $sr->post('/admin/counters/{id:number}/delete', [CountersController::class, 'delete'])->name('admin.counters.delete');

            $sr->get('/admin/maintenance', [MaintenanceTasksController::class, 'index'])->name('admin.maintenance');
            $sr->get('/admin/update', [SystemUpdateController::class, 'index'])->name('admin.update');
            $sr->post('/admin/update/run', [SystemUpdateController::class, 'run'])->name('admin.update.run');
            $sr->get('/admin/update/status', [SystemUpdateController::class, 'status'])->name('admin.update.status');
            $sr->post('/admin/maintenance/run', [MaintenanceTasksController::class, 'run'])->name('admin.maintenance.run');

            $sr->get('/admin/karma', [KarmaController::class, 'index'])->name('admin.karma');
            $sr->post('/admin/karma', [KarmaController::class, 'save'])->name('admin.karma.save');
            $sr->get('/admin/karma/clear', [KarmaController::class, 'clearConfirm'])->name('admin.karma.clear');
            $sr->post('/admin/karma/reset', [KarmaController::class, 'reset'])->name('admin.karma.reset');

            $sr->get('/admin/bans/amnesty', [AmnestyController::class, 'form'])->name('admin.bans.amnesty');
            $sr->post('/admin/bans/amnesty', [AmnestyController::class, 'apply'])->name('admin.bans.amnesty.apply');

            $sr->get('/admin/users/{id:number}/delete', [DeleteUserController::class, 'index'])->name('admin.users.delete');
            $sr->post('/admin/users/{id:number}/delete', [DeleteUserController::class, 'delete'])->name('admin.users.delete.run');
            $sr->get('/admin/users/cleanup', [UserCleanupController::class, 'index'])->name('admin.users.cleanup');
            $sr->get('/admin/users/cleanup/confirm', [UserCleanupController::class, 'confirm'])->name('admin.users.cleanup.confirm');
            $sr->post('/admin/users/cleanup', [UserCleanupController::class, 'clean'])->name('admin.users.cleanup.run');

            $sr->get('/admin/languages', [LanguagesController::class, 'index'])->name('admin.languages');
            $sr->post('/admin/languages', [LanguagesController::class, 'save'])->name('admin.languages.save');
            $sr->get('/admin/languages/{code}', [LanguageCoverageController::class, 'language'])->name('admin.languages.coverage');
            $sr->get('/admin/languages/{code}/{domain}', [LanguageCoverageController::class, 'domain'])->name('admin.languages.coverage.domain');
        });
        $superGroup->addMiddleware(SuperAdminAccessMiddleware::class)->adminArea();
    });
    $adminGroup->adminArea();
};
