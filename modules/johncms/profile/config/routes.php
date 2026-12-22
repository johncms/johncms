<?php

declare(strict_types=1);

use Johncms\Modules\Profile\Application\Controllers\AccountController;
use Johncms\Modules\Profile\Application\Controllers\ActivityController;
use Johncms\Modules\Profile\Application\Controllers\AvatarController;
use Johncms\Modules\Profile\Application\Controllers\BanController;
use Johncms\Modules\Profile\Application\Controllers\ChangePasswordController;
use Johncms\Modules\Profile\Application\Controllers\EditProfileController;
use Johncms\Modules\Profile\Application\Controllers\IpHistoryController;
use Johncms\Modules\Profile\Application\Controllers\KarmaController;
use Johncms\Modules\Profile\Application\Controllers\LegacyProfileController;
use Johncms\Modules\Profile\Application\Controllers\MentionProfileController;
use Johncms\Modules\Profile\Application\Controllers\MentionSuggestionsController;
use Johncms\Modules\Profile\Application\Controllers\PhotoController;
use Johncms\Modules\Profile\Application\Controllers\ProfileController;
use Johncms\Modules\Profile\Application\Controllers\LinkedAccountsController;
use Johncms\Modules\Profile\Application\Controllers\SessionsController;
use Johncms\Modules\Profile\Application\Controllers\SettingsController;
use Johncms\Modules\Profile\Application\Middlewares\AuthorizedUserMiddleware;
use Johncms\Http\Middleware\RequireConfirmationMiddleware;
use Johncms\Router\RouteCollection;
use Johncms\Users\LegacyProfileUrl;
use Johncms\Comments\CommentRoutes;
use Johncms\Modules\Profile\Application\Comments\ProfileGuestbookCommentSubject;

return static function (RouteCollection $router): void {
    // Routes migrated to the new architecture (require an authenticated user)
    $profileGroup = $router->group('', function (RouteCollection $r): void {
        $r->get('/profile/account', AccountController::class)->name('profile.account');
        $r->get('/profile/accounts', [LinkedAccountsController::class, 'index'])->name('profile.accounts');
        $r->post('/profile/accounts', [LinkedAccountsController::class, 'detach'])->name('profile.accounts.detach');
        $r->get('/profile/sessions', [SessionsController::class, 'index'])->name('profile.sessions');
        $r->post('/profile/sessions', [SessionsController::class, 'revoke'])->name('profile.sessions.revoke');
        $r->post('/profile/sessions/close-others', [SessionsController::class, 'revokeOthers'])
            ->name('profile.sessions.revoke-others');
        $r->get('/profile/settings', [SettingsController::class, 'general'])->name('profile.settings');
        $r->post('/profile/settings', [SettingsController::class, 'saveGeneral'])->name('profile.settings.save');
        $r->post('/profile/settings/reset', [SettingsController::class, 'resetGeneral'])->name('profile.settings.reset');
        $r->get('/profile/settings/forum', [SettingsController::class, 'forum'])->name('profile.settings.forum');
        $r->post('/profile/settings/forum', [SettingsController::class, 'saveForum'])->name('profile.settings.forum.save');
        $r->post('/profile/settings/forum/reset', [SettingsController::class, 'resetForum'])->name('profile.settings.forum.reset');
        $r->get('/profile/settings/mail', [SettingsController::class, 'mail'])->name('profile.settings.mail');
        $r->post('/profile/settings/mail', [SettingsController::class, 'saveMail'])->name('profile.settings.mail.save');
        $r->get('/profile/{id:number}/ip-history', IpHistoryController::class)->name('profile.ip-history');
        $r->get('/profile/password', [ChangePasswordController::class, 'form'])->name('profile.password');
        $r->post('/profile/password', [ChangePasswordController::class, 'change'])->name('profile.password.change');
        // The guestbook of a profile: the comments of the core, under the address it always had.
        CommentRoutes::register($r, '/profile/{id:number}/guestbook', ProfileGuestbookCommentSubject::TYPE, 'profile.guestbook');
        $r->get('/profile/{id:number}/edit', [EditProfileController::class, 'form'])->name('profile.edit');
        $r->post('/profile/{id:number}/edit', [EditProfileController::class, 'save'])->name('profile.edit.save');
        $r->post('/profile/{id:number}/edit/delete-avatar', [EditProfileController::class, 'deleteAvatar'])->name('profile.edit.delete-avatar')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/profile/{id:number}/edit/delete-photo', [EditProfileController::class, 'deletePhoto'])->name('profile.edit.delete-photo')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->get('/profile/{id:number}/edit/avatar', [AvatarController::class, 'form'])->name('profile.edit.avatar');
        $r->post('/profile/{id:number}/edit/avatar', [AvatarController::class, 'upload'])->name('profile.edit.avatar.upload');
        $r->get('/profile/{id:number}/edit/photo', [PhotoController::class, 'form'])->name('profile.edit.photo');
        $r->post('/profile/{id:number}/edit/photo', [PhotoController::class, 'upload'])->name('profile.edit.photo.upload');
        $r->get('/profile/{id:number}/activity', [ActivityController::class, 'messages'])->name('profile.activity');
        $r->get('/profile/{id:number}/activity/topics', [ActivityController::class, 'topics'])->name('profile.activity.topics');
        $r->get('/profile/{id:number}/activity/comments', [ActivityController::class, 'comments'])->name('profile.activity.comments');
        $r->get('/profile/{id:number}/karma', [KarmaController::class, 'index'])->name('profile.karma');
        $r->get('/profile/{id:number}/karma/new', [KarmaController::class, 'newResponses'])->name('profile.karma.new');
        $r->get('/profile/{id:number}/karma/vote', [KarmaController::class, 'voteForm'])->name('profile.karma.vote');
        $r->post('/profile/{id:number}/karma/vote', [KarmaController::class, 'vote'])->name('profile.karma.vote.submit');
        $r->post('/profile/{id:number}/karma/clean', [KarmaController::class, 'clean'])->name('profile.karma.clean.confirm')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/profile/{id:number}/karma/delete/{voteId:number}', [KarmaController::class, 'delete'])->name('profile.karma.delete.confirm')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->get('/profile/{id:number}/bans', [BanController::class, 'history'])->name('profile.bans');
        $r->get('/profile/{id:number}/bans/new', [BanController::class, 'createForm'])->name('profile.bans.new');
        $r->post('/profile/{id:number}/bans/new', [BanController::class, 'create'])->name('profile.bans.new.submit');
        $r->post('/profile/{id:number}/bans/clear', [BanController::class, 'clear'])->name('profile.bans.clear.confirm')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/profile/{id:number}/bans/{banId:number}/cancel', [BanController::class, 'cancel'])->name('profile.bans.cancel.confirm')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/profile/{id:number}/bans/{banId:number}/delete', [BanController::class, 'delete'])->name('profile.bans.delete.confirm')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        // The link of a mention: the login as written in the text.
        $r->get('/profile/@{login:slug}', MentionProfileController::class)->name('profile.mention');
        // What the editor suggests after "@".
        $r->get('/profile/mentions', MentionSuggestionsController::class)->name('profile.mention-suggestions');
    });
    $profileGroup->addMiddleware(AuthorizedUserMiddleware::class);

    // The addresses of JohnCMS 9 and older: /profile/?user=5, /users/profile.php?user=5.
    foreach (LegacyProfileUrl::PATHS as $index => $path) {
        $router->get($path, LegacyProfileController::class)->name('profile.legacy.' . $index);
    }

    // Open to guests as well: the controller gives them the card, where the site and the member allow it.
    $router->get('/profile/{id:number}', ProfileController::class)->name('profile.view');
};
