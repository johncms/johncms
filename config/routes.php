<?php

declare(strict_types=1);

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Http\Controller\ExternalAuthController;
use Johncms\Http\Controller\FileController;
use Johncms\Http\Controller\ImpersonationController;
use Johncms\Http\Controller\SiteManifestController;
use Johncms\Http\Controller\SmileyPickerController;
use Johncms\Http\Controller\StyleGuideController;
use Johncms\Reactions\Controllers\ReactionsController;
use Johncms\Router\RouteCollection;
use Johncms\Smilies\VisitorSmilies;

return static function (RouteCollection $router): void {
    $router->get('/style-guide', StyleGuideController::class)
        ->name('style_guide')
        ->permission(CorePermissions::ADMIN_ACCESS);

    // The name and the icon of the site on a home screen. The theme carries the base of it.
    $router->get(SiteManifestController::URL, SiteManifestController::class)->name('site.manifest');

    // Stored files that the web server cannot hand out itself, because their disk is not public.
    // The address is built by FileStore::DOWNLOAD_PATH, which is what the modules render.
    $router->get('/file/{id:number}', [FileController::class, 'download'])->name('file.download');

    // The smilies of the editor. A core route: every module that takes a text draws the editor.
    $router->get(VisitorSmilies::URL, SmileyPickerController::class)->name('smilies.picker');

    // The reactions under the objects of every module: a core route keyed by the kind of the
    // object, which the module declares through ReactionSubjectInterface.
    $router->get('/reactions', [ReactionsController::class, 'catalog'])->name('reactions.catalog');
    $router->post('/reactions/{subject}/{id:number}', [ReactionsController::class, 'toggle'])
        ->name('reactions.toggle')
        ->requirements(['subject' => '[a-z0-9_]+']);
    $router->get('/reactions/{subject}/{id:number}/users', [ReactionsController::class, 'reactors'])
        ->name('reactions.users')
        ->requirements(['subject' => '[a-z0-9_]+']);

    // Browsing as another user. Core routes rather than routes of the admin module: leaving has to
    // work from every page of the site, and the banner offering it is drawn by the theme.
    $router->post('/impersonation/start/{id:number}', [ImpersonationController::class, 'start'])
        ->name('impersonation.start')
        ->permission(CorePermissions::USERS_IMPERSONATE);
    // No permission on the way back: whoever is inside an impersonated session must always be
    // able to get out of it, and the account they are browsing as holds nothing.
    $router->post('/impersonation/stop', [ImpersonationController::class, 'stop'])
        ->name('impersonation.stop');

    // Signing in through an external service. Core routes for the same reason: both login screens
    // draw the buttons, and the callback address is parameterised by the provider key so a module
    // adding a service needs no routes of its own.
    //
    // The fixed paths come first: `complete` matches the provider pattern too, and the matcher
    // answers with the first route that fits — declared the other way round, this screen would be
    // "start signing in with the service called complete".
    $router->get('/auth/complete', [ExternalAuthController::class, 'profileForm'])->name('auth.external.complete');
    $router->post('/auth/complete', [ExternalAuthController::class, 'completeProfile'])
        ->name('auth.external.complete.save');
    $router->get('/auth/{provider}', [ExternalAuthController::class, 'start'])
        ->name('auth.external.start')
        ->requirements(['provider' => '[a-z0-9_-]+']);
    // The provider posts or redirects here; it never carries our CSRF token, and the round trip
    // is guarded by state and PKCE instead.
    $router->map(['GET', 'POST'], '/auth/{provider}/callback', [ExternalAuthController::class, 'callback'])
        ->name('auth.external.callback')
        ->requirements(['provider' => '[a-z0-9_-]+'])
        ->withoutCsrf();
};
